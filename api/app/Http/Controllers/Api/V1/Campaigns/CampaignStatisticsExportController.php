<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Reporting\ReportingPeriod;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\ExportCampaignStatisticsRequest;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Queries\Campaigns\CampaignStatistics;
use App\Services\Audit\AuditLogger;
use App\Services\Campaigns\CampaignStatisticsExporter;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports des statistiques de campagnes (US-3.11), tracés dans l'audit.
 */
class CampaignStatisticsExportController extends Controller
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Classeur Excel des statistiques (mêmes filtres que l'écran).
     */
    public function excel(ExportCampaignStatisticsRequest $request, CampaignStatisticsExporter $exporter): StreamedResponse
    {
        $period = $this->period($request);
        $steering = $request->managesCampaigns();
        $stats = (new CampaignStatistics($period, $request->filters(), $steering))->run();
        $context = $this->context($request, array_column($stats['campaigns'], 'name', 'id'));
        $this->trace($request, $period, 'xlsx');

        return response()->streamDownload(
            fn () => $exporter->write('php://output', $stats, $period, $context, $steering),
            sprintf('statistiques-appels-%s-%s.xlsx', $period->toArray()['from'], $period->toArray()['to']),
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    /**
     * Tracer la génération du PDF des statistiques (produit dans le navigateur).
     */
    public function pdf(ExportCampaignStatisticsRequest $request): Response
    {
        $this->trace($request, $this->period($request), 'pdf');

        return response()->noContent();
    }

    private function period(ExportCampaignStatisticsRequest $request): ReportingPeriod
    {
        return $request->period((string) $this->settings->get(Setting::Timezone));
    }

    private function trace(ExportCampaignStatisticsRequest $request, ReportingPeriod $period, string $format): void
    {
        $this->audit->record('campaign.statistics-exported', metadata: [
            'format' => $format,
            ...$period->toArray(),
            'filters' => array_filter($request->filters()),
        ], actor: $request->user());
    }

    /**
     * Filtres appliqués, en clair. 🛡️ Un agent ne lit que les noms déjà présents dans ses chiffres.
     *
     * @param  array<array-key, string>  $campaigns  noms par ULID
     * @return array<string, string>
     */
    private function context(ExportCampaignStatisticsRequest $request, array $campaigns): array
    {
        $filters = $request->filters();
        /** @var User $actor */
        $actor = $request->user();
        $context = [];

        if ($filters['campaign'] !== null) {
            $context['Campagne'] = $campaigns[$filters['campaign']]
                ?? ($request->managesCampaigns() ? Campaign::query()->where('ulid', $filters['campaign'])->value('name') : null)
                ?? '—';
        }
        if ($request->managesCampaigns()) {
            if ($filters['agent'] !== null) {
                $context['Agent'] = User::query()->where('ulid', $filters['agent'])->value('name') ?? '—';
            }
            if ($filters['team'] !== null) {
                $context['Équipe'] = Team::query()->where('ulid', $filters['team'])->value('name') ?? '—';
            }
        } else {
            $context['Agent'] = $actor->name;
        }

        return [...$context, 'Généré par' => $actor->name];
    }
}
