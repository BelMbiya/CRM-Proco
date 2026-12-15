<?php

namespace App\Http\Requests\Campaigns\Concerns;

use App\Models\Campaign;
use App\Models\User;
use App\Rules\EligibleCampaignAgent;
use Illuminate\Validation\Rule;

/**
 * Options d'attribution communes à l'import d'un fichier et à l'ajout de clients du CRM (US-B3, B4) :
 * `none` (non attribués), `agent` (un seul agent), `distribute` (parts égales entre plusieurs).
 */
trait ValidatesAssignment
{
    /**
     * @return array<string, mixed>
     */
    protected function assignmentRules(): array
    {
        return [
            'assignment_mode' => ['sometimes', Rule::in(['none', 'agent', 'distribute'])],
            'agents' => [
                Rule::requiredIf(fn () => in_array($this->input('assignment_mode'), ['agent', 'distribute'], true)),
                'array',
                $this->input('assignment_mode') === 'agent' ? 'max:1' : 'max:200',
            ],
            'agents.*' => ['bail', 'required', 'string', 'ulid', 'distinct:ignore_case', new EligibleCampaignAgent($this->assignmentCampaign())],
        ];
    }

    /**
     * Options à conserver avec la demande (identifiants internes, dans l'ordre choisi).
     *
     * @return array{mode: 'none'|'agent'|'distribute', agents: list<int>}
     */
    public function assignment(): array
    {
        /** @var 'none'|'agent'|'distribute' $mode */
        $mode = $this->validated('assignment_mode', 'none');
        /** @var list<string> $ulids */
        $ulids = array_map('strtolower', $mode === 'none' ? [] : $this->validated('agents', []));
        $ids = User::query()->whereIn('ulid', $ulids)->pluck('id', 'ulid');

        return ['mode' => $mode, 'agents' => array_map(fn (string $ulid) => (int) $ids[$ulid], $ulids)];
    }

    private function assignmentCampaign(): Campaign
    {
        /** @var Campaign */
        return $this->route('campaign');
    }
}
