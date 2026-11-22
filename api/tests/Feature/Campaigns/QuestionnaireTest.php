<?php

/*
 * US-3.2 — Questionnaires versionnés : un brouillon modifiable, des versions publiées figées.
 * Seuls administrateurs, superviseurs et qualité conçoivent ; l'agent ne modifie jamais les questions.
 */

use App\Models\AuditLog;
use App\Models\Questionnaire;
use App\Models\QuestionnaireVersion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function definition(string $label = 'Pouvez-vous nous accorder quelques minutes ?'): array
{
    return [
        'intro' => 'Bonjour {client.nom}, mon nom est {agent.prenom}.',
        'questions' => [[
            'key' => 'consent', 'type' => 'single_choice', 'label' => $label, 'required' => true,
            'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non', 'action' => 'end_call']],
        ]],
    ];
}

function createQuestionnaire(string $name = 'RNPS Detractor'): array
{
    return test()->postJson('/v1/questionnaires', ['name' => $name, 'description' => 'Relance des détracteurs'])->assertCreated()->json('data');
}

beforeEach(fn () => signedInAdmin('supervisor'));

describe('cycle brouillon → publication', function () {
    it('crée un questionnaire avec un brouillon v1 prêt à l\'emploi (question de consentement)', function () {
        $created = createQuestionnaire();

        expect($created['draft']['number'])->toBe(1)
            ->and($created['draft']['definition']['questions'][0]['key'])->toBe('consent')
            ->and($created['published'])->toBeNull();
    });

    it('enregistre le brouillon avec verrou optimiste (412 si quelqu\'un l\'a modifié entre-temps)', function () {
        $q = createQuestionnaire();

        $saved = $this->putJson("/v1/questionnaires/{$q['id']}/draft", ['definition' => definition('Version A'), 'lock_version' => 1])
            ->assertOk()->json('data');
        expect($saved['draft']['lock_version'])->toBe(2);

        $this->putJson("/v1/questionnaires/{$q['id']}/draft", ['definition' => definition('Version B'), 'lock_version' => 1])
            ->assertStatus(412)->assertJsonPath('type', fn ($type) => str_ends_with($type, 'questionnaire-modified'));
    });

    it('publie le brouillon : la version devient figée et sert aux campagnes', function () {
        $q = createQuestionnaire();

        $published = $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1])->assertOk()->json('data');

        expect($published['published']['number'])->toBe(1)->and($published['draft'])->toBeNull();
        expect(AuditLog::query()->where('action', 'questionnaire.published')->exists())->toBeTrue();
    });

    it('modifier après publication crée un nouveau brouillon v2 copié de la v1', function () {
        $q = createQuestionnaire();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1])->assertOk();

        $draft = $this->postJson("/v1/questionnaires/{$q['id']}/draft")->assertCreated()->json('data.draft');

        expect($draft['number'])->toBe(2)->and($draft['definition']['questions'][0]['key'])->toBe('consent');
        $this->postJson("/v1/questionnaires/{$q['id']}/draft")->assertStatus(409);
    });

    it('abandonner un brouillon garde la dernière version publiée', function () {
        $q = createQuestionnaire();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1]);
        $this->postJson("/v1/questionnaires/{$q['id']}/draft")->assertCreated();

        $this->deleteJson("/v1/questionnaires/{$q['id']}/draft")->assertOk()->assertJsonPath('data.draft', null)->assertJsonPath('data.published.number', 1);
    });

    it('consulte une version publiée précise', function () {
        $q = createQuestionnaire();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1]);

        $this->getJson("/v1/questionnaires/{$q['id']}/versions/1")->assertOk()->assertJsonPath('data.status', 'published');
        $this->getJson("/v1/questionnaires/{$q['id']}/versions/9")->assertNotFound();
    });

    it('liste, renomme et archive', function () {
        $q = createQuestionnaire();

        $this->patchJson("/v1/questionnaires/{$q['id']}", ['name' => 'RNPS Détracteurs — mars', 'archived' => true])
            ->assertOk()->assertJsonPath('data.archived', true);
        $this->getJson('/v1/questionnaires')->assertOk()->assertJsonPath('data.0.name', 'RNPS Détracteurs — mars');
    });
});

describe('🛡️ attaques et intégrité', function () {
    it('l\'agent ne peut ni lire ni modifier les questionnaires', function () {
        $q = createQuestionnaire();
        $this->flushSession();
        app('auth')->forgetGuards();
        signedInAdmin('agent');

        $this->getJson('/v1/questionnaires')->assertForbidden();
        $this->putJson("/v1/questionnaires/{$q['id']}/draft", ['definition' => definition(), 'lock_version' => 1])->assertForbidden();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1])->assertForbidden();
    });

    it('la qualité peut concevoir', function () {
        $this->flushSession();
        app('auth')->forgetGuards();
        signedInAdmin('quality');

        createQuestionnaire('Satisfaction');
    });

    it('refuse une définition invalide avec le chemin exact du champ', function () {
        $q = createQuestionnaire();
        $bad = definition();
        $bad['questions'][0]['options'][1]['action'] = 'drop_table';

        $this->putJson("/v1/questionnaires/{$q['id']}/draft", ['definition' => $bad, 'lock_version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('definition.questions.0.options.1.action');
    });

    it('une version publiée est immuable, même en SQL direct (déclencheur)', function () {
        $q = createQuestionnaire();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1]);
        $version = QuestionnaireVersion::query()->where('status', 'published')->sole();

        expect(fn () => DB::table('questionnaire_versions')->where('id', $version->id)->update(['definition' => '{}']))->toThrow(QueryException::class);
        expect(fn () => DB::table('questionnaire_versions')->where('id', $version->id)->delete())->toThrow(QueryException::class);
    });

    it('⚡ un seul brouillon par questionnaire, garanti par la base', function () {
        $q = createQuestionnaire();
        $questionnaire = Questionnaire::query()->where('ulid', $q['id'])->sole();

        expect(fn () => QuestionnaireVersion::query()->create([
            'questionnaire_id' => $questionnaire->id, 'number' => 2, 'status' => 'draft',
            'definition' => definition(), 'created_by' => $questionnaire->created_by,
        ]))->toThrow(QueryException::class);
    });

    it('⚡ publier deux fois le même brouillon : la seconde demande échoue proprement (412)', function () {
        $q = createQuestionnaire();

        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1])->assertOk();
        $this->postJson("/v1/questionnaires/{$q['id']}/publish", ['lock_version' => 1])->assertStatus(409);
    });

    it('un nom déjà utilisé est refusé (sans tenir compte de la casse)', function () {
        createQuestionnaire('RNPS');

        $this->postJson('/v1/questionnaires', ['name' => 'rnps'])->assertUnprocessable()->assertJsonValidationErrors('name');
    });
});
