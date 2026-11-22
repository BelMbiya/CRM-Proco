<?php

/*
 * US-3.2 — Définition d'un questionnaire : structure validée côté serveur, quoi que l'interface envoie.
 * Modèle : la campagne « RNPS Detractor » (consentement, langue, raison de non-participation, préoccupation).
 */

use App\Domain\Campaign\OptionAction;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Domain\Campaign\ScriptVariables;
use App\Http\Requests\Campaigns\SaveQuestionnaireDraftRequest;
use Illuminate\Validation\ValidationException;

function rnpsDefinition(array $overrides = []): array
{
    return array_replace_recursive([
        'intro' => 'Bonjour {client.nom}, c\'est {commanditaire} qui vous appelle. Mon nom est {agent.prenom}.',
        'closing' => 'Merci pour votre disponibilité.',
        'questions' => [
            [
                'key' => 'consent', 'type' => 'single_choice', 'label' => 'Pouvez-vous nous accorder quelques minutes ?', 'required' => true,
                'options' => [
                    ['key' => 'yes', 'label' => 'Oui'],
                    ['key' => 'no', 'label' => 'Non', 'action' => 'end_call'],
                    ['key' => 'later', 'label' => 'Me rappeler', 'action' => 'callback'],
                ],
            ],
            [
                'key' => 'language', 'type' => 'single_choice', 'label' => 'Nous pouvons parler en quelle langue ?', 'required' => true,
                'options' => [['key' => 'fr', 'label' => 'Français'], ['key' => 'ln', 'label' => 'Lingala'], ['key' => 'sw', 'label' => 'Swahili']],
            ],
            [
                'key' => 'reason', 'type' => 'single_choice', 'label' => 'Pourquoi n\'avez-vous pas participé ?', 'required' => true,
                'options' => [['key' => 'no_time', 'label' => 'Je n\'avais pas le temps'], ['key' => 'participated', 'label' => 'J\'ai participé au sondage', 'action' => 'out_of_target']],
            ],
            [
                'key' => 'other_concern', 'type' => 'single_choice', 'label' => 'Avez-vous une autre préoccupation ?', 'required' => true,
                'options' => [['key' => 'yes', 'label' => 'Oui', 'action' => 'create_ticket'], ['key' => 'no', 'label' => 'Non']],
            ],
            [
                'key' => 'details', 'type' => 'long_text', 'label' => 'Précisez', 'required' => false,
                'visible_if' => ['question' => 'other_concern', 'equals' => ['yes']],
            ],
            ['key' => 'score', 'type' => 'nps', 'label' => 'Recommanderiez-vous Vodacom ?', 'required' => false],
        ],
    ], $overrides);
}

function invalidField(array $definition): array
{
    try {
        QuestionnaireDefinition::fromArray($definition);
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('accepte et normalise le questionnaire de la campagne actuelle', function () {
    $definition = QuestionnaireDefinition::fromArray(rnpsDefinition());

    expect($definition->questions)->toHaveCount(6)
        ->and($definition->toArray()['questions'][0]['options'][1]['action'])->toBe('end_call')
        ->and($definition->toArray()['questions'][1]['options'][0]['action'])->toBeNull()
        ->and($definition->toArray()['questions'][4]['help'])->toBeNull();
});

it('expose les actions déclenchées par une réponse', function () {
    $definition = QuestionnaireDefinition::fromArray(rnpsDefinition());

    expect($definition->actionFor('consent', 'later'))->toBe(OptionAction::Callback)
        ->and($definition->actionFor('other_concern', 'yes'))->toBe(OptionAction::CreateTicket)
        ->and($definition->actionFor('language', 'fr'))->toBeNull();
});

it('remplit les variables du script, et seulement celles connues', function () {
    $text = ScriptVariables::render('Bonjour {client.nom}, mon nom est {agent.prenom}.', ['client.nom' => 'M. Kabeya', 'agent.prenom' => 'Esther']);

    expect($text)->toBe('Bonjour M. Kabeya, mon nom est Esther.')
        ->and(ScriptVariables::render('Bonjour {client.nom}', []))->toBe('Bonjour Mr/Mme');
});

describe('🛡️ refus', function () {
    it('un type de question inconnu', function () {
        expect(invalidField(rnpsDefinition(['questions' => [5 => ['type' => 'html']]])))->toContain('questions.5.type');
    });

    it('deux questions avec la même clé', function () {
        expect(invalidField(rnpsDefinition(['questions' => [1 => ['key' => 'consent']]])))->toContain('questions.1.key');
    });

    it('une question à choix sans options, ou une option en double', function () {
        $empty = rnpsDefinition();
        $empty['questions'][1]['options'] = [];
        expect(invalidField($empty))->toContain('questions.1.options');
        expect(invalidField(rnpsDefinition(['questions' => [1 => ['options' => [1 => ['key' => 'fr']]]]])))->toContain('questions.1.options.1.key');
    });

    it('une action inconnue', function () {
        expect(invalidField(rnpsDefinition(['questions' => [0 => ['options' => [0 => ['action' => 'delete_customer']]]]])))->toContain('questions.0.options.0.action');
    });

    it('une condition sur une question inconnue, postérieure ou sans choix', function () {
        expect(invalidField(rnpsDefinition(['questions' => [4 => ['visible_if' => ['question' => 'ghost']]]])))->toContain('questions.4.visible_if.question');
        expect(invalidField(rnpsDefinition(['questions' => [1 => ['visible_if' => ['question' => 'score', 'equals' => ['9']]]]])))->toContain('questions.1.visible_if.question');
        expect(invalidField(rnpsDefinition(['questions' => [4 => ['visible_if' => ['equals' => ['maybe']]]]])))->toContain('questions.4.visible_if.equals');
    });

    it('une variable de script inconnue (aucune injection de données arbitraires)', function () {
        expect(invalidField(rnpsDefinition(['intro' => 'Bonjour {client.password}'])))->toContain('intro');
        expect(invalidField(rnpsDefinition(['questions' => [0 => ['label' => 'Bonjour {user.email}']]])))->toContain('questions.0.label');
    });

    it('un questionnaire vide, trop long ou des textes démesurés', function () {
        expect(invalidField(['questions' => []]))->toContain('questions');
        expect(invalidField(['questions' => array_fill(0, 51, ['key' => 'x', 'type' => 'short_text', 'label' => 'x'])]))->toContain('questions');
        expect(invalidField(rnpsDefinition(['questions' => [0 => ['label' => str_repeat('a', 501)]]])))->toContain('questions.0.label');
    });

    it('une clé de question mal formée (elle devient une colonne d\'export)', function () {
        expect(invalidField(rnpsDefinition(['questions' => [0 => ['key' => '=cmd|calc']]])))->toContain('questions.0.key');
    });

    it('des bornes incohérentes sur un nombre', function () {
        $definition = rnpsDefinition();
        $definition['questions'][] = ['key' => 'age', 'type' => 'number', 'label' => 'Âge', 'min' => 10, 'max' => 5];

        expect(invalidField($definition))->toContain('questions.6.max');
    });
});

it('le corps documenté de l\'API reprend exactement les champs de la définition', function () {
    $documented = collect((new SaveQuestionnaireDraftRequest)->rules())
        ->keys()
        ->filter(fn (string $key) => str_starts_with($key, 'definition.'))
        ->map(fn (string $key) => substr($key, strlen('definition.')))
        ->values()->all();

    expect($documented)->toEqualCanonicalizing(array_keys(QuestionnaireDefinition::rules()));
});
