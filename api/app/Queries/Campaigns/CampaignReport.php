<?php

namespace App\Queries\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\QuestionType;
use App\Models\CallAttempt;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rapport de résultats d'une campagne (US-3.8), en SQL agrégé sur le périmètre filtré :
 * issues, répartition des réponses par question (ce que l'on analysait à la main dans Excel),
 * note moyenne, productivité par agent. Requêtes groupées : nombre constant, pas de N+1.
 */
final class CampaignReport
{
    public function __construct(private readonly Campaign $campaign, private readonly CampaignCallsQuery $calls) {}

    /**
     * @return array{calls: int, outcomes: array<string, int>, questions: list<array{key: string, label: string, type: string, answered: int, options: list<array{key: string, label: string, count: int}>, average: float|null, distribution: list<array{value: int|float, count: int}>}>, agents: list<array{id: string, name: string, calls: int, completed: int, average_duration_seconds: int}>}
     */
    public function run(): array
    {
        $attempts = $this->calls->build()->select('call_attempts.id');

        /** @var array<string, int> $outcomes */
        $outcomes = array_fill_keys(array_map(fn (CallOutcome $o) => $o->value, CallOutcome::cases()), 0);
        $counts = $this->calls->build()->toBase()->selectRaw('outcome, count(*) as total')->groupBy('outcome')->pluck('total', 'outcome');
        foreach ($counts as $outcome => $total) {
            $outcomes[(string) $outcome] = (int) $total;
        }

        return [
            'calls' => array_sum($outcomes),
            'outcomes' => $outcomes,
            'questions' => $this->questions($attempts),
            'agents' => $this->agents(),
        ];
    }

    /**
     * @param  Builder<CallAttempt>  $attempts
     * @return list<array{key: string, label: string, type: string, answered: int, options: list<array{key: string, label: string, count: int}>, average: float|null, distribution: list<array{value: int|float, count: int}>}>
     */
    private function questions($attempts): array
    {
        $definition = $this->campaign->questionnaireVersion?->definitionData();
        if ($definition === null) {
            return [];
        }

        // Choix uniques (valeur texte) et choix multiples (tableau déplié) : comptes par choix.
        $single = DB::table('call_answers')
            ->whereIn('call_attempt_id', $attempts)
            ->whereRaw("jsonb_typeof(value) = 'string'")
            ->selectRaw("question_key, value #>> '{}' as choice, count(*) as total")
            ->groupBy('question_key', 'choice');

        $choices = DB::table('call_answers')
            // La fonction est évaluée avant le WHERE : on lui passe un tableau vide pour une valeur simple.
            ->crossJoin(DB::raw("jsonb_array_elements_text(CASE WHEN jsonb_typeof(call_answers.value) = 'array' THEN call_answers.value ELSE '[]'::jsonb END) as element(choice)"))
            ->whereIn('call_attempt_id', $attempts)
            ->selectRaw('question_key, element.choice as choice, count(*) as total')
            ->groupBy('question_key', 'element.choice')
            ->unionAll($single)
            ->get()
            ->groupBy('question_key');

        $stats = DB::table('call_answers')
            ->whereIn('call_attempt_id', $attempts)
            ->selectRaw("question_key, count(*) as answered, avg(CASE WHEN jsonb_typeof(value) = 'number' THEN (value #>> '{}')::numeric END) as average")
            ->groupBy('question_key')
            ->get()
            ->keyBy('question_key');

        // Notes et nombres : combien de fois chaque valeur (une requête pour toutes les questions).
        $values = DB::table('call_answers')
            ->whereIn('call_attempt_id', $attempts)
            ->whereRaw("jsonb_typeof(value) = 'number'")
            ->selectRaw("question_key, (value #>> '{}')::numeric as value, count(*) as total")
            ->groupBy('question_key', 'value')
            ->orderBy('value')
            ->get()
            ->groupBy('question_key');

        $result = [];
        foreach ($definition['questions'] as $question) {
            $counted = collect($choices->get($question['key'], []))->pluck('total', 'choice');
            $stat = $stats->get($question['key']);
            $type = QuestionType::from($question['type']);
            $numeric = in_array($type, [QuestionType::Nps, QuestionType::Number], true);

            $result[] = [
                'key' => $question['key'],
                'label' => $question['label'],
                'type' => $question['type'],
                'answered' => (int) ($stat->answered ?? 0),
                'options' => array_map(fn (array $option): array => [
                    'key' => $option['key'],
                    'label' => $option['label'],
                    'count' => (int) ($counted[$option['key']] ?? 0),
                ], $question['options']),
                'average' => $numeric && isset($stat->average) ? round((float) $stat->average, 1) : null,
                'distribution' => $numeric ? $this->distribution($type, collect($values->get($question['key'], []))) : [],
            ];
        }

        return $result;
    }

    /**
     * Répartition des valeurs : pour un NPS, toujours les 11 notes de 0 à 10 (zéros compris) afin
     * que l'écran montre aussi les notes que personne n'a données.
     *
     * @param  Collection<int, object{value: string, total: int|string}>  $rows
     * @return list<array{value: int|float, count: int}>
     */
    private function distribution(QuestionType $type, Collection $rows): array
    {
        $number = fn (mixed $value): int|float => fmod((float) $value, 1.0) === 0.0 ? (int) $value : (float) $value;

        if ($type === QuestionType::Nps) {
            $counts = $rows->mapWithKeys(fn (object $row) => [(int) $row->value => (int) $row->total]);

            return array_map(fn (int $score): array => ['value' => $score, 'count' => (int) ($counts[$score] ?? 0)], range(0, 10));
        }

        return array_values($rows->map(fn (object $row): array => ['value' => $number($row->value), 'count' => (int) $row->total])->all());
    }

    /**
     * @return list<array{id: string, name: string, calls: int, completed: int, average_duration_seconds: int}>
     */
    private function agents(): array
    {
        $rows = $this->calls->build()->toBase()
            ->join('users', 'users.id', '=', 'call_attempts.agent_id')
            ->selectRaw('users.ulid as id, users.name as name, count(*) as calls')
            ->selectRaw("count(*) filter (where call_attempts.outcome = 'completed') as completed")
            ->selectRaw('avg(call_attempts.duration_seconds) as average_duration')
            ->groupBy('users.ulid', 'users.name')
            ->orderByDesc('calls')
            ->get();

        $agents = [];
        foreach ($rows as $row) {
            $agents[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'calls' => (int) $row->calls,
                'completed' => (int) $row->completed,
                'average_duration_seconds' => (int) round((float) $row->average_duration),
            ];
        }

        return $agents;
    }
}
