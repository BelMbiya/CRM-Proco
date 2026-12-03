<?php

namespace App\Services\Pv;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\AnswerText;
use App\Domain\Campaign\AnswerValidator;
use App\Domain\Campaign\QuestionType;
use App\Domain\Campaign\ScriptVariables;
use App\Domain\Shared\PhoneNumber;
use App\Enums\Setting;
use App\Models\CallAttempt;
use App\Models\Campaign;
use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PV Excel d'un appel (US-3.13) : même contenu que le PV PDF — version EXACTE du questionnaire,
 * questions réellement posées (conditions appliquées), réponses en clair.
 */
final class CallPv
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function download(CallAttempt $attempt, Campaign $campaign): StreamedResponse
    {
        $contact = $attempt->contact;
        $phone = PhoneNumber::fromE164($contact->phone)->international();
        $version = $attempt->questionnaireVersion;

        return PvWorkbook::download(
            sprintf('pv-appel-%s-%s.xlsx', ltrim($contact->phone, '+'), $this->local($attempt->ended_at)?->format('Y-m-d')),
            'Procès-verbal d\'appel',
            [
                'Campagne' => $campaign->name,
                'Commanditaire' => $campaign->sponsor,
                'Période ciblée' => $campaign->period_label,
                'Questionnaire' => sprintf('%s (version %d)', $version->questionnaire->name, $version->number),
                'Agent' => $attempt->agent->name,
                'Début de l\'appel' => $this->date($attempt->started_at),
                'Fin de l\'appel' => $this->date($attempt->ended_at),
                'Durée' => sprintf('%d min %02d', intdiv($attempt->duration_seconds, 60), $attempt->duration_seconds % 60),
                'Numéro appelé' => $phone,
                'Client' => $contact->displayName() ?? 'Non identifié',
                'Issue' => $attempt->outcome->label(),
                'Rappel prévu' => $this->date($attempt->callback_at),
                'Ticket créé' => $attempt->ticket?->reference,
                'Notes de l\'agent' => $attempt->notes,
            ],
            [['title' => 'Questions et réponses', 'rows' => $this->answers($attempt, $campaign, $phone), 'empty' => 'Aucune question posée (client non joint).']],
        );
    }

    /**
     * @return list<list<string>>
     */
    private function answers(CallAttempt $attempt, Campaign $campaign, string $phone): array
    {
        $answers = $attempt->answerMap();
        if ($answers === []) {
            return [];
        }

        $variables = [
            'client.nom' => $attempt->contact->displayName(),
            'client.telephone' => $phone,
            'agent.nom' => $attempt->agent->name,
            'agent.prenom' => explode(' ', trim($attempt->agent->name))[0],
            'campagne.nom' => $campaign->name,
            'campagne.periode' => $campaign->period_label,
            'commanditaire' => $campaign->sponsor,
        ];

        $rows = [];
        foreach ($attempt->questionnaireVersion->definitionData()['questions'] as $question) {
            if (! AnswerValidator::isVisible($question, $answers)) {
                continue;
            }
            $value = $answers[$question['key']] ?? null;
            $text = AnswerText::of($question, $value);
            $rows[] = [
                (count($rows) + 1).'. '.ScriptVariables::render($question['label'], $variables),
                $text === '' ? 'Sans réponse' : ($question['type'] === QuestionType::Nps->value ? "{$text} / 10" : $text),
            ];
        }

        return $rows;
    }

    private function local(?CarbonInterface $date): ?CarbonInterface
    {
        return $date?->copy()->setTimezone((string) $this->settings->get(Setting::Timezone));
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $this->local($date)?->format('d/m/Y H:i');
    }
}
