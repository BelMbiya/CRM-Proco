<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardRequest;
use App\Models\User;
use App\Queries\Dashboard\DashboardQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    /**
     * Tableau de bord (US-2.5) : file ouverte, activité de la période, respect des délais,
     * temps par statut, charge par agent, plaintes par catégorie — sur le périmètre visible.
     *
     * Période : `from` / `to` (AAAA-MM-JJ, 366 jours au plus ; défaut : 30 derniers jours).
     * Filtres : `team`, `category` (sous-catégories comprises).
     *
     * @response array{data: array{period: array{from: string, to: string, created: int, resolved: int}, open: array{total: int, by_status: array<string, int>, by_priority: array<string, int>, unassigned: int, breached: int}, daily: list<array{date: string, created: int, resolved: int}>, sla: array{first_response_rate: float|null, resolution_rate: float|null, avg_first_response_minutes: int|null, median_resolution_minutes: int|null}, time_in_status: list<array{status: string, label: string, avg_minutes: int, transitions: int}>, workload: list<array{id: string, name: string, open: int, resolved: int}>, categories: list<array{id: string, name: string, created: int}>}}
     */
    public function __invoke(DashboardRequest $request, SettingsRepository $settings): JsonResponse
    {
        $validated = $request->validated();

        $timezone = (string) $settings->get(Setting::Timezone);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $to = isset($validated['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['to'], $timezone) : $today;
        $to = $to instanceof CarbonImmutable ? $to : $today;
        $from = isset($validated['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['from'], $timezone) : $to->subDays(29);

        if (! $from instanceof CarbonImmutable || $from > $to) {
            throw ValidationException::withMessages(['from' => 'La période est invalide (début après la fin).']);
        }
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => 'La période ne peut pas dépasser un an.']);
        }

        /** @var User $user */
        $user = $request->user();
        $team = isset($validated['team']) ? strtolower((string) $validated['team']) : null;
        $category = isset($validated['category']) ? strtolower((string) $validated['category']) : null;

        // Cache court par utilisateur et filtres : un écran ouvert par toute une équipe ne
        // recalcule pas les mêmes agrégats à chaque rafraîchissement.
        $key = 'dashboard:'.$user->id.':'.md5(implode('|', [$from->format('Y-m-d'), $to->format('Y-m-d'), $team, $category]));

        $data = Cache::remember($key, 60, fn () => (new DashboardQuery($user, $from, $to, $timezone, $team, $category))->run());

        return response()->json(['data' => $data]);
    }
}
