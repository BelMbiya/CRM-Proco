<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\CampaignStatisticsRequest;
use App\Queries\Campaigns\CampaignStatistics;
use Illuminate\Http\JsonResponse;

class CampaignStatisticsController extends Controller
{
    /**
     * Statistiques des campagnes d'appels (US-3.10) : totaux, issues, jour par jour, par campagne, par agent.
     *
     * Période : `from` / `to` (AAAA-MM-JJ, un an au plus ; défaut : aujourd'hui). Pilotage : toutes les
     * campagnes ; agent : uniquement ses propres appels (`contacts` vaut alors `null`).
     *
     * @response array{data: array{period: array{from: string, to: string}, totals: array{calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, agents: int, campaigns: int}, outcomes: array<string, int>, daily: list<array{date: string, calls: int, completed: int}>, campaigns: list<array{id: string, name: string, status: array{value: 'draft'|'active'|'paused'|'completed'|'archived', label: 'Brouillon'|'Active'|'En pause'|'Terminée'|'Archivée'}, calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, agents: int, contacts: array{total: int, done: int}|null}>, agents: list<array{id: string, name: string, team: array{id: string, name: string}|null, calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, campaigns: int}>}}
     */
    public function __invoke(CampaignStatisticsRequest $request, SettingsRepository $settings): JsonResponse
    {
        $period = $request->period((string) $settings->get(Setting::Timezone));

        return response()->json(['data' => [
            'period' => $period->toArray(),
            ...(new CampaignStatistics($period, $request->filters(), $request->managesCampaigns()))->run(),
        ]]);
    }
}
