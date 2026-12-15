<?php

namespace App\Services\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketStatus;
use App\Enums\Setting;
use App\Models\Campaign;
use App\Models\ContactImport;
use App\Models\TicketCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clients du CRM ajoutés à une campagne (US-B4) : un numéro par client (le principal d'abord),
 * filtres en liste blanche (validés par la requête HTTP), jamais de SQL construit avec une valeur.
 */
class CustomerSelection
{
    /** Même plafond qu'un import de fichier. */
    public const MAX_ROWS = ContactListImporter::MAX_ROWS;

    private const BATCH = 500;

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Aperçu : numéros concernés, dont ceux déjà dans la campagne (non ajoutés une seconde fois).
     *
     * @param  array<string, mixed>  $filters
     * @return array{count: int, already_in_campaign: int}
     */
    public function preview(Campaign $campaign, array $filters): array
    {
        $selection = $this->query($filters);

        $row = DB::query()->fromSub($selection, 's')
            ->selectRaw('count(*) AS total, count(*) FILTER (WHERE EXISTS (SELECT 1 FROM campaign_contacts c WHERE c.campaign_id = ? AND c.phone = s.phone)) AS present', [$campaign->id])
            ->first();

        return ['count' => (int) ($row->total ?? 0), 'already_in_campaign' => (int) ($row->present ?? 0)];
    }

    /**
     * Ajoute la sélection à la campagne, par lots (`ON CONFLICT DO NOTHING` : aucun doublon).
     */
    public function insert(ContactImport $import): ImportReport
    {
        $report = new ImportReport;
        $batch = [];
        $now = CarbonImmutable::now();

        foreach ($this->query($import->filters ?? [])->lazy(self::BATCH) as $row) {
            if ($report->totalRows >= self::MAX_ROWS) {
                $report->error(0, 'Limite de 20 000 numéros atteinte : affinez les filtres pour ajouter le reste.');
                break;
            }
            $report->totalRows++;

            $batch[] = [
                'ulid' => strtolower((string) Str::ulid()),
                'campaign_id' => $import->campaign_id,
                'import_id' => $import->id,
                'phone' => $row->phone,
                'name' => $row->name_pending ? null : mb_substr((string) $row->name, 0, 120),
                'customer_id' => $row->customer_id,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= self::BATCH) {
                $this->flush($batch, $report);
            }
        }
        $this->flush($batch, $report);

        return $report;
    }

    /**
     * Un numéro par client : le principal, sinon le plus ancien.
     *
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        $timezone = (string) $this->settings->get(Setting::Timezone);
        $day = fn (string $date) => CarbonImmutable::parse($date, $timezone)->startOfDay()->utc();

        $query = DB::table('customer_phones as p')
            ->join('customers as cu', 'cu.id', '=', 'p.customer_id')
            ->selectRaw('DISTINCT ON (p.customer_id) p.customer_id, p.phone, cu.name, cu.name_pending')
            ->orderBy('p.customer_id')
            ->orderByDesc('p.is_primary')
            ->orderBy('p.id');

        if (isset($filters['language'])) {
            $query->where('cu.preferred_language', $filters['language']);
        }
        if (isset($filters['created_from'])) {
            $query->where('cu.created_at', '>=', $day((string) $filters['created_from']));
        }
        if (isset($filters['created_to'])) {
            $query->where('cu.created_at', '<', $day((string) $filters['created_to'])->addDay());
        }

        $ticketFilters = array_intersect_key($filters, array_flip(['ticket_category', 'ticket_open', 'ticket_from', 'ticket_to']));
        if ($ticketFilters !== []) {
            $query->whereExists(function (Builder $tickets) use ($filters, $day): void {
                $tickets->selectRaw('1')->from('tickets as t')->whereColumn('t.customer_id', 'cu.id');

                if (isset($filters['ticket_category'])) {
                    // Une catégorie racine couvre aussi ses sous-catégories (deux niveaux au plus).
                    $tickets->whereIn('t.category_id', TicketCategory::query()
                        ->select('id')
                        ->where('ulid', $filters['ticket_category'])
                        ->orWhereIn('parent_id', TicketCategory::query()->select('id')->where('ulid', $filters['ticket_category'])));
                }
                if (($filters['ticket_open'] ?? false) === true) {
                    $tickets->whereIn('t.status', array_map(fn (TicketStatus $status) => $status->value, TicketStatus::open()));
                }
                if (isset($filters['ticket_from'])) {
                    $tickets->where('t.created_at', '>=', $day((string) $filters['ticket_from']));
                }
                if (isset($filters['ticket_to'])) {
                    $tickets->where('t.created_at', '<', $day((string) $filters['ticket_to'])->addDay());
                }
            });
        }

        return $query;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(array &$batch, ImportReport $report): void
    {
        if ($batch === []) {
            return;
        }

        $created = DB::table('campaign_contacts')->insertOrIgnore($batch);
        $report->created += $created;
        $report->duplicates += count($batch) - $created;
        $batch = [];
    }
}
