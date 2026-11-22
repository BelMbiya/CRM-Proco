<?php

namespace App\Services\Campaigns;

use App\Domain\Campaign\QuestionnaireDefinition;
use App\Exceptions\Http\ProblemException;
use App\Models\Questionnaire;
use App\Models\QuestionnaireVersion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'un questionnaire (US-3.2) : brouillon unique → publication figée → nouveau brouillon.
 *
 * Concurrence : écritures conditionnelles atomiques (`UPDATE … WHERE lock_version = ?` /
 * `WHERE status = 'draft'`), unicité du brouillon garantie par un index partiel — jamais de
 * lecture-puis-écriture non protégée.
 */
class QuestionnaireManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Brouillon de départ : la question de consentement des campagnes observées. */
    public static function starterDefinition(): QuestionnaireDefinition
    {
        return QuestionnaireDefinition::fromArray([
            'intro' => 'Bonjour {client.nom}, c\'est {commanditaire} qui vous appelle. Mon nom est {agent.prenom}. '
                .'Nous vous appelons dans le cadre d\'une enquête afin d\'améliorer nos services.',
            'closing' => 'Merci pour votre disponibilité. Bonne journée.',
            'questions' => [[
                'key' => 'consent',
                'type' => 'single_choice',
                'label' => 'Pouvez-vous nous accorder quelques minutes d\'entretien ?',
                'required' => true,
                'options' => [
                    ['key' => 'yes', 'label' => 'Oui'],
                    ['key' => 'no', 'label' => 'Non', 'action' => 'end_call'],
                    ['key' => 'later', 'label' => 'Me rappeler', 'action' => 'callback'],
                ],
            ]],
        ]);
    }

    public function create(User $actor, string $name, ?string $description): Questionnaire
    {
        return DB::transaction(function () use ($actor, $name, $description): Questionnaire {
            $questionnaire = Questionnaire::query()->create([
                'name' => trim($name),
                'description' => $description === null || trim($description) === '' ? null : trim($description),
                'created_by' => $actor->id,
            ]);

            $questionnaire->versions()->create([
                'number' => 1,
                'status' => QuestionnaireVersion::DRAFT,
                'definition' => self::starterDefinition()->toArray(),
                'created_by' => $actor->id,
            ]);

            $this->audit->record('questionnaire.created', target: $questionnaire, actor: $actor);

            return $questionnaire;
        });
    }

    /**
     * @param  array{name?: string, description?: string|null, archived?: bool}  $changes
     */
    public function update(User $actor, Questionnaire $questionnaire, array $changes): Questionnaire
    {
        $attributes = [];
        if (array_key_exists('name', $changes)) {
            $attributes['name'] = trim($changes['name']);
        }
        if (array_key_exists('description', $changes)) {
            $attributes['description'] = $changes['description'] === null || trim($changes['description']) === '' ? null : trim($changes['description']);
        }
        if (array_key_exists('archived', $changes)) {
            $attributes['archived_at'] = $changes['archived'] ? ($questionnaire->archived_at ?? now()) : null;
        }

        return DB::transaction(function () use ($actor, $questionnaire, $attributes): Questionnaire {
            $before = $questionnaire->only(array_keys($attributes));
            $questionnaire->forceFill($attributes)->save();
            $this->audit->record('questionnaire.updated', target: $questionnaire, changes: ['before' => $before, 'after' => $questionnaire->only(array_keys($attributes))], actor: $actor);

            return $questionnaire;
        });
    }

    public function saveDraft(User $actor, Questionnaire $questionnaire, QuestionnaireDefinition $definition, int $lockVersion): Questionnaire
    {
        return DB::transaction(function () use ($actor, $questionnaire, $definition, $lockVersion): Questionnaire {
            $draft = $this->draftOrFail($questionnaire);

            $updated = QuestionnaireVersion::query()
                ->whereKey($draft->id)
                ->where('status', QuestionnaireVersion::DRAFT)
                ->where('lock_version', $lockVersion)
                ->update([
                    'definition' => json_encode($definition->toArray(), JSON_THROW_ON_ERROR),
                    'lock_version' => DB::raw('lock_version + 1'),
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                throw ProblemException::questionnaireModified((int) QuestionnaireVersion::query()->whereKey($draft->id)->value('lock_version'));
            }

            $questionnaire->touch();
            $this->audit->record('questionnaire.draft-saved', target: $questionnaire, metadata: ['version' => $draft->number], actor: $actor);

            return $questionnaire;
        });
    }

    public function publish(User $actor, Questionnaire $questionnaire, int $lockVersion): Questionnaire
    {
        return DB::transaction(function () use ($actor, $questionnaire, $lockVersion): Questionnaire {
            $draft = $this->draftOrFail($questionnaire);

            // Revalidation au moment de figer : une définition stockée invalide ne part jamais en campagne.
            $draft->toDefinition();

            $updated = QuestionnaireVersion::query()
                ->whereKey($draft->id)
                ->where('status', QuestionnaireVersion::DRAFT)
                ->where('lock_version', $lockVersion)
                ->update(['status' => QuestionnaireVersion::PUBLISHED, 'published_by' => $actor->id, 'published_at' => now(), 'updated_at' => now()]);

            if ($updated === 0) {
                throw ProblemException::questionnaireModified((int) QuestionnaireVersion::query()->whereKey($draft->id)->value('lock_version'));
            }

            $questionnaire->touch();
            $this->audit->record('questionnaire.published', target: $questionnaire, metadata: ['version' => $draft->number], actor: $actor);

            return $questionnaire;
        });
    }

    /** Nouveau brouillon, copie de la dernière version publiée (409 s'il en existe déjà un). */
    public function newDraft(User $actor, Questionnaire $questionnaire): Questionnaire
    {
        try {
            return DB::transaction(function () use ($actor, $questionnaire): Questionnaire {
                /** @var Questionnaire $locked */
                $locked = Questionnaire::query()->whereKey($questionnaire->id)->lockForUpdate()->firstOrFail();
                $latest = $locked->versions()->orderByDesc('number')->first();

                $locked->versions()->create([
                    'number' => ($latest->number ?? 0) + 1,
                    'status' => QuestionnaireVersion::DRAFT,
                    'definition' => $latest->definition ?? self::starterDefinition()->toArray(),
                    'created_by' => $actor->id,
                ]);

                $this->audit->record('questionnaire.draft-created', target: $locked, actor: $actor);

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::questionnaireDraftExists();
        }
    }

    /** Abandonne le brouillon (seulement s'il existe une version publiée à laquelle revenir). */
    public function discardDraft(User $actor, Questionnaire $questionnaire): Questionnaire
    {
        return DB::transaction(function () use ($actor, $questionnaire): Questionnaire {
            $draft = $this->draftOrFail($questionnaire);

            if (! $questionnaire->versions()->where('status', QuestionnaireVersion::PUBLISHED)->exists()) {
                throw ProblemException::questionnaireNeverPublished();
            }

            QuestionnaireVersion::query()->whereKey($draft->id)->where('status', QuestionnaireVersion::DRAFT)->delete();
            $this->audit->record('questionnaire.draft-discarded', target: $questionnaire, metadata: ['version' => $draft->number], actor: $actor);

            return $questionnaire;
        });
    }

    private function draftOrFail(Questionnaire $questionnaire): QuestionnaireVersion
    {
        return $questionnaire->draft()->first() ?? throw ProblemException::questionnaireNoDraft();
    }
}
