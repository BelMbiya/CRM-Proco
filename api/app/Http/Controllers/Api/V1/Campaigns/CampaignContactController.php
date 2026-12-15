<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\ContactStatus;
use App\Enums\Setting;
use App\Exceptions\Http\ProblemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\ImportContactsRequest;
use App\Http\Requests\Campaigns\ImportCustomersRequest;
use App\Http\Requests\Campaigns\StoreCampaignContactRequest;
use App\Http\Resources\Campaigns\CampaignContactResource;
use App\Http\Resources\Campaigns\ContactImportResource;
use App\Jobs\ImportCampaignContacts;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\ContactImport;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Campaigns\CustomerSelection;
use App\Services\Customers\CustomerPhoneBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Liste d'appels d'une campagne (US-3.4) : import (fichier ou clients du CRM, attribué ou non :
 * US-B3, B4), ajout manuel, avancement. Réservé à `campaigns.manage`.
 */
class CampaignContactController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Importer une liste (CSV ou Excel) : traitée en file d'attente, suivre l'état avec GET.
     */
    public function import(ImportContactsRequest $request, Campaign $campaign): JsonResponse
    {
        $this->ensureOpen($campaign);
        $file = $request->file('file');
        abort_unless($file !== null, 422);

        // Nom de stockage aléatoire : le nom fourni n'est jamais utilisé comme chemin.
        $path = $file->storeAs('contact-imports', Str::ulid().'.'.strtolower($file->getClientOriginalExtension()), ContactImport::DISK);
        abort_if($path === false, 500);

        $import = DB::transaction(function () use ($request, $campaign, $file, $path): ContactImport {
            /** @var User $actor */
            $actor = $request->user();
            $import = $campaign->imports()->create([
                'user_id' => $actor->id,
                'source' => ContactImport::SOURCE_FILE,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                'path' => $path,
                'assignment' => $request->assignment(),
                'status' => ContactImport::PENDING,
            ]);

            $this->audit->record('campaign.contacts-imported', target: $campaign, metadata: ['import' => $import->ulid], actor: $actor);
            ImportCampaignContacts::dispatch($import->id);

            return $import;
        });

        return (new ContactImportResource($import->fresh() ?? $import))->response()->setStatusCode(202);
    }

    /**
     * Clients du CRM : nombre de numéros concernés par les filtres, dont ceux déjà dans la campagne.
     *
     * @response array{data: array{count: int, already_in_campaign: int}}
     */
    public function previewCustomers(ImportCustomersRequest $request, Campaign $campaign, CustomerSelection $selection): JsonResponse
    {
        return response()->json(['data' => $selection->preview($campaign, $request->filters())]);
    }

    /**
     * Ajouter des clients du CRM (filtres en liste blanche) : en file d'attente, suivi comme un import.
     */
    public function importCustomers(ImportCustomersRequest $request, Campaign $campaign): JsonResponse
    {
        $this->ensureOpen($campaign);

        $import = DB::transaction(function () use ($request, $campaign): ContactImport {
            /** @var User $actor */
            $actor = $request->user();
            $import = $campaign->imports()->create([
                'user_id' => $actor->id,
                'source' => ContactImport::SOURCE_CUSTOMERS,
                'original_name' => 'Clients du CRM',
                'filters' => $request->filters(),
                'assignment' => $request->assignment(),
                'status' => ContactImport::PENDING,
            ]);

            $this->audit->record('campaign.customers-added', target: $campaign, metadata: ['import' => $import->ulid, 'filters' => $request->filters()], actor: $actor);
            ImportCampaignContacts::dispatch($import->id);

            return $import;
        });

        return (new ContactImportResource($import->fresh() ?? $import))->response()->setStatusCode(202);
    }

    /**
     * État et rapport d'un import.
     */
    public function showImport(Campaign $campaign, ContactImport $import): ContactImportResource
    {
        Gate::authorize('manage', Campaign::class);

        return new ContactImportResource($import);
    }

    /**
     * Ajouter un numéro à la main (409 s'il figure déjà dans la liste).
     */
    public function store(StoreCampaignContactRequest $request, Campaign $campaign, CustomerPhoneBook $phoneBook): JsonResponse
    {
        $this->ensureOpen($campaign);
        $phone = $request->phone();

        try {
            // Transaction dédiée (point de sauvegarde) : la violation d'unicité n'annule pas la suite.
            // Numéro connu : l'identité de la fiche client est reprise (elle fait foi sur la saisie).
            $customer = $phoneBook->find($phone);
            $contact = DB::transaction(fn () => $campaign->contacts()->create([
                'phone' => $phone->e164,
                'name' => $customer !== null && ! $customer->name_pending ? $customer->name : $request->contactName(),
                'customer_id' => $customer?->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::contactExists();
        }

        return (new CampaignContactResource($contact->fresh() ?? $contact))->response()->setStatusCode(201);
    }

    /**
     * Avancement de la liste : contacts par statut et appels passés aujourd'hui.
     *
     * @response array{data: array{total: int, by_status: array<string, int>, calls_today: int, completed_today: int}}
     */
    public function progress(Campaign $campaign, SettingsRepository $settings): JsonResponse
    {
        Gate::authorize('manage', Campaign::class);

        /** @var array<string, int> $byStatus */
        $byStatus = array_fill_keys(array_map(fn (ContactStatus $s) => $s->value, ContactStatus::cases()), 0);
        $counts = CampaignContact::query()->where('campaign_id', $campaign->id)
            ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        foreach ($counts as $status => $total) {
            $byStatus[(string) $status] = (int) $total;
        }

        $startOfDay = CarbonImmutable::now((string) $settings->get(Setting::Timezone))->startOfDay()->utc();
        $today = DB::table('call_attempts')->where('campaign_id', $campaign->id)->where('ended_at', '>=', $startOfDay)
            ->selectRaw("count(*) as calls, count(*) filter (where outcome = 'completed') as completed")->first();

        return response()->json(['data' => [
            'total' => array_sum($byStatus),
            'by_status' => $byStatus,
            'calls_today' => (int) ($today->calls ?? 0),
            'completed_today' => (int) ($today->completed ?? 0),
        ]]);
    }

    /** La liste ne s'alimente plus une fois la campagne terminée ou archivée. */
    private function ensureOpen(Campaign $campaign): void
    {
        if (! $campaign->status->isEditable()) {
            throw ProblemException::campaignClosed();
        }
    }
}
