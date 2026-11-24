<?php

namespace App\Models;

use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Version d'un questionnaire. Publiée = figée (déclencheur PostgreSQL) : c'est elle que les
 * campagnes et les réponses référencent.
 *
 * @property int $id
 * @property string $ulid
 * @property int $questionnaire_id
 * @property int $number
 * @property string $status
 * @property array<string, mixed> $definition
 * @property int $lock_version
 * @property int $created_by
 * @property int|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Questionnaire $questionnaire clé étrangère non nulle
 */
class QuestionnaireVersion extends Model
{
    use HasUlids, UsesTimestampTz;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    protected $guarded = ['id', 'ulid'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'number' => 'integer',
            'lock_version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Questionnaire, $this> */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /**
     * Définition stockée (validée à l'écriture), typée pour le contrat OpenAPI.
     *
     * @return array{intro: string|null, closing: string|null, questions: list<array{key: string, type: 'single_choice'|'multiple_choice'|'short_text'|'long_text'|'number'|'date'|'nps', label: string, help: string|null, required: bool, options: list<array{key: string, label: string, action: 'end_call'|'callback'|'create_ticket'|'out_of_target'|null, profile_value?: string|null}>, min: float|null, max: float|null, visible_if: array{question: string, equals: list<string>}|null, profile_field?: 'preferred_language'|null}>}
     */
    public function definitionData(): array
    {
        /** @var array{intro: string|null, closing: string|null, questions: list<array{key: string, type: 'single_choice'|'multiple_choice'|'short_text'|'long_text'|'number'|'date'|'nps', label: string, help: string|null, required: bool, options: list<array{key: string, label: string, action: 'end_call'|'callback'|'create_ticket'|'out_of_target'|null, profile_value?: string|null}>, min: float|null, max: float|null, visible_if: array{question: string, equals: list<string>}|null, profile_field?: 'preferred_language'|null}>} */
        return $this->definition;
    }

    /** Définition déjà validée à l'écriture ; relue comme objet valeur pour la logique métier. */
    public function toDefinition(): QuestionnaireDefinition
    {
        return QuestionnaireDefinition::fromArray($this->definition);
    }
}
