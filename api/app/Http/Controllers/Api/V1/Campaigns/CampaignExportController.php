<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Exceptions\Http\ProblemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\StoreCampaignExportRequest;
use App\Http\Resources\Campaigns\CampaignExportResource;
use App\Jobs\GenerateCampaignExport;
use App\Models\Campaign;
use App\Models\CampaignExport;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Exports Excel des résultats (US-3.7) : demandés ici, générés en file d'attente, privés à leur auteur.
 */
class CampaignExportController extends Controller
{
    /**
     * Demander un export (mêmes filtres que la liste des appels) : suivre l'état avec GET.
     */
    public function store(StoreCampaignExportRequest $request, Campaign $campaign): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $export = DB::transaction(function () use ($request, $campaign, $actor): CampaignExport {
            $export = $campaign->exports()->create([
                'user_id' => $actor->id,
                'filters' => $request->filters(),
                'status' => CampaignExport::PENDING,
                'expires_at' => now()->addHours(CampaignExport::TTL_HOURS),
            ]);
            GenerateCampaignExport::dispatch($export->id);

            return $export;
        });

        return (new CampaignExportResource($export->fresh() ?? $export))->response()->setStatusCode(202);
    }

    /**
     * État d'un export (le sien uniquement ; sinon 404).
     */
    public function show(Request $request, Campaign $campaign, CampaignExport $export): CampaignExportResource
    {
        return new CampaignExportResource($this->own($request, $export));
    }

    /**
     * Télécharger le fichier : 409 s'il n'est pas prêt, 410 s'il a expiré.
     */
    public function download(Request $request, Campaign $campaign, CampaignExport $export, AuditLogger $audit): StreamedResponse
    {
        $file = $this->own($request, $export);

        if ($file->status !== CampaignExport::READY || $file->path === null) {
            throw new ProblemException(409, 'export-not-ready', 'Export pas encore prêt.', 'Le fichier est en cours de préparation.');
        }
        if (! $file->isDownloadable()) {
            throw new ProblemException(410, 'export-expired', 'Export expiré.', 'Ce lien a expiré : relancez l\'export.');
        }

        $audit->record('campaign.results-downloaded', target: $campaign, metadata: ['export' => $file->ulid, 'rows' => $file->row_count]);

        return Storage::disk(CampaignExport::DISK)->download(
            $file->path,
            sprintf('campagne-%s-%s.xlsx', Str::slug($campaign->name), $file->created_at->format('Y-m-d-His')),
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    /** 🛡️ Un export appartient à son auteur : celui d'un autre répond 404 (pas d'énumération). */
    private function own(Request $request, CampaignExport $export): CampaignExport
    {
        if ($export->user_id !== $request->user()?->getAuthIdentifier()) {
            throw new NotFoundHttpException;
        }

        return $export;
    }
}
