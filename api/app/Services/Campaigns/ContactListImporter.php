<?php

namespace App\Services\Campaigns;

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use App\Domain\Shared\PhoneNumber;
use App\Models\ContactImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Import d'une liste d'appels (US-3.4), exécuté en file d'attente (jamais dans la requête HTTP).
 *
 * - Lecture en flux (OpenSpout) : mémoire constante, quelle que soit la taille du fichier.
 * - En-tête détecté (« Numéro », « Téléphone », « Nom »…) ; sans en-tête : 1re colonne = numéro.
 * - Numéros normalisés (+243…) ; ligne invalide signalée avec son numéro de ligne.
 * - Insertion par lots `ON CONFLICT DO NOTHING` : un réimport ne crée jamais de doublon.
 * - Clients existants reconnus en une seule requête (jointure sur les numéros connus).
 * - Le fichier source est supprimé à la fin (minimisation des données personnelles).
 * - Bases d'appel (US-B3, B4) : colonne « Agent » (identifiant ou e-mail) prioritaire, puis
 *   l'option choisie à l'import (un agent, ou répartition) ; source « clients du CRM » possible.
 */
class ContactListImporter
{
    public function __construct(
        private readonly AgentBaseManager $bases,
        private readonly CustomerSelection $selection,
    ) {}

    public const MAX_ROWS = 20000;

    private const BATCH = 500;

    private const PHONE_HEADER = '/t[ée]l[ée]phone|num[ée]ro|phone|mobile|msisdn|gsm/iu';

    private const NAME_HEADER = '/^\s*(nom|name|client|abonn[ée])/iu';

    private const AGENT_HEADER = '/^\s*(agent|attribu|conseill|t[ée]l[ée]op[ée]rat)/iu';

    public function run(ContactImport $import): void
    {
        $import->forceFill(['status' => ContactImport::PROCESSING])->save();

        try {
            $fromCustomers = $import->source === ContactImport::SOURCE_CUSTOMERS;
            $report = ($fromCustomers
                ? $this->selection->insert($import)
                : $this->read($import, Storage::disk(ContactImport::DISK)->path((string) $import->path))
            )->toAttributes();

            $recognized = $fromCustomers ? $report['created_count'] : DB::update(
                // Numéro connu : fiche liée et nom de la fiche (il fait foi sur celui du fichier, sauf nom provisoire). Une seule requête.
                'UPDATE campaign_contacts c SET customer_id = p.customer_id, name = CASE WHEN cu.name_pending THEN c.name ELSE left(cu.name, 120) END, updated_at = now()
                 FROM customer_phones p JOIN customers cu ON cu.id = p.customer_id
                 WHERE c.import_id = ? AND c.customer_id IS NULL AND p.phone = c.phone',
                [$import->id],
            );

            $import->forceFill([
                ...$report,
                ...$this->assign($import),
                'recognized_count' => $recognized,
                'status' => ContactImport::DONE,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            Log::error('Échec de l\'import d\'une liste d\'appels.', ['import' => $import->ulid, 'exception' => $e]);
            $import->forceFill([
                'status' => ContactImport::FAILED,
                'errors' => [['line' => 0, 'reason' => 'Fichier illisible : vérifiez qu\'il s\'agit d\'un CSV ou d\'un Excel (.xlsx).']],
                'finished_at' => now(),
            ])->save();
        } finally {
            if ($import->path !== null) {
                Storage::disk(ContactImport::DISK)->delete($import->path);
            }
        }
    }

    /**
     * Après insertion : l'option d'attribution choisie s'applique aux numéros restés sans agent
     * (la colonne « Agent » a déjà servi), puis le rapport compte les numéros par agent.
     *
     * @return array{assigned: list<array{agent_id: string, name: string, count: int}>, unassigned_count: int}
     */
    private function assign(ContactImport $import): array
    {
        $campaign = $import->campaign()->firstOrFail();
        $mode = $import->assignment['mode'] ?? 'none';
        $wanted = $import->assignment['agents'] ?? [];

        if ($mode !== 'none' && $wanted !== []) {
            // Toujours éligibles au moment du traitement (un agent a pu changer d'équipe entre-temps).
            $eligible = $this->bases->eligible($campaign)->whereIn('id', $wanted)->get()->keyBy('id');
            // Ordre choisi à l'écran conservé (il décide qui reçoit le reste d'une division).
            $agents = new EloquentCollection(array_values(array_filter(array_map(fn (int $id) => $eligible->get($id), $wanted))));

            if ($mode === 'agent' && $agents->isNotEmpty()) {
                $this->bases->assignImport($campaign, $agents->first(), $import->id);
            } elseif ($mode === 'distribute' && $agents->isNotEmpty()) {
                /** @var User $actor */
                $actor = User::query()->findOrFail($import->user_id);
                $this->bases->distribute($actor, $campaign, $agents, AgentBaseManager::MODE_EQUAL, importId: $import->id);
            }
        }

        $rows = DB::table('campaign_contacts as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.assigned_to')
            ->where('c.import_id', $import->id)
            ->groupBy('u.id', 'u.ulid', 'u.name')
            ->orderBy('u.name')
            ->selectRaw('u.ulid, u.name, count(*) AS total')
            ->get();

        return [
            'assigned' => array_values(array_map(fn (object $row): array => [
                'agent_id' => (string) $row->ulid,
                'name' => (string) $row->name,
                'count' => (int) $row->total,
            ], $rows->whereNotNull('ulid')->all())),
            'unassigned_count' => (int) ($rows->firstWhere('ulid', null)->total ?? 0),
        ];
    }

    /**
     * Agents qui peuvent recevoir les numéros, par identifiant et par e-mail (en minuscules).
     *
     * @return array<string, int>
     */
    private function agentDirectory(ContactImport $import): array
    {
        $directory = [];
        foreach ($this->bases->eligible($import->campaign()->firstOrFail())->get(['users.id', 'users.username', 'users.email']) as $agent) {
            $directory[mb_strtolower($agent->username)] = $agent->id;
            if ($agent->email !== '') {
                $directory[mb_strtolower($agent->email)] = $agent->id;
            }
        }

        return $directory;
    }

    private function read(ContactImport $import, string $path): ImportReport
    {
        $region = (string) config('crm.phone.default_region');
        $reader = $this->reader($import->original_name, $path);
        $reader->open($path);

        $report = new ImportReport;
        $agents = null;
        $seen = [];
        $batch = [];
        $columns = null;
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = $this->cells($row);

                    if ($columns === null) {
                        $columns = $this->columns($cells);
                        if ($columns['header']) {
                            continue;
                        }
                    }

                    if ($report->totalRows >= self::MAX_ROWS) {
                        $report->error($line, 'Limite de 20 000 lignes atteinte : le reste du fichier est ignoré.');
                        break 2;
                    }
                    $report->totalRows++;

                    try {
                        $phone = PhoneNumber::parse($cells[$columns['phone']] ?? '', $region)->e164;
                    } catch (InvalidPhoneNumber) {
                        $report->invalid++;
                        $report->error($line, 'Numéro de téléphone invalide.');

                        continue;
                    }

                    if (isset($seen[$phone])) {
                        $report->duplicates++;

                        continue;
                    }
                    $seen[$phone] = true;

                    $name = $columns['name'] === null ? '' : trim($cells[$columns['name']] ?? '');

                    // Colonne « Agent » : l'agent doit pouvoir appeler cette campagne, sinon non attribué.
                    $assignee = null;
                    $agentCell = $columns['agent'] === null ? '' : trim($cells[$columns['agent']] ?? '');
                    if ($agentCell !== '') {
                        $agents ??= $this->agentDirectory($import);
                        $assignee = $agents[mb_strtolower($agentCell)] ?? null;
                        if ($assignee === null) {
                            $report->error($line, 'Agent « '.mb_substr($agentCell, 0, 60).' » inconnu ou hors des équipes de la campagne : numéro importé sans attribution.');
                        }
                    }

                    $batch[] = [
                        'ulid' => strtolower((string) Str::ulid()),
                        'campaign_id' => $import->campaign_id,
                        'import_id' => $import->id,
                        'phone' => $phone,
                        'name' => $name === '' ? null : mb_substr($name, 0, 120),
                        'status' => 'pending',
                        'assigned_to' => $assignee,
                        'assigned_at' => $assignee === null ? null : now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    if (count($batch) >= self::BATCH) {
                        $this->flush($batch, $report);
                    }
                }

                break; // Première feuille seulement.
            }
        } finally {
            $reader->close();
        }

        $this->flush($batch, $report);

        return $report;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(array &$batch, ImportReport $report): void
    {
        if ($batch === []) {
            return;
        }

        // Conflit sur (campagne, numéro) : déjà dans la liste (import précédent ou ajout manuel).
        $created = DB::table('campaign_contacts')->insertOrIgnore($batch);
        $report->created += $created;
        $report->duplicates += count($batch) - $created;
        $batch = [];
    }

    /**
     * @return list<string>
     */
    private function cells(Row $row): array
    {
        return array_values(array_map(function (mixed $value): string {
            if (is_float($value) && floor($value) === $value) {
                return number_format($value, 0, '', '');
            }

            return is_scalar($value) ? trim((string) $value) : '';
        }, $row->toArray()));
    }

    /**
     * Repère l'en-tête : colonnes du numéro, du nom et de l'agent. Sans en-tête : numéro en 1re colonne.
     *
     * @param  list<string>  $cells
     * @return array{header: bool, phone: int, name: int|null, agent: int|null}
     */
    private function columns(array $cells): array
    {
        $phone = null;
        $name = null;
        $agent = null;
        foreach ($cells as $index => $cell) {
            if ($phone === null && preg_match(self::PHONE_HEADER, $cell) === 1) {
                $phone = $index;
            } elseif ($agent === null && preg_match(self::AGENT_HEADER, $cell) === 1) {
                $agent = $index;
            } elseif ($name === null && preg_match(self::NAME_HEADER, $cell) === 1) {
                $name = $index;
            }
        }

        if ($phone !== null) {
            return ['header' => true, 'phone' => $phone, 'name' => $name, 'agent' => $agent];
        }

        return ['header' => false, 'phone' => 0, 'name' => count($cells) > 1 ? 1 : null, 'agent' => null];
    }

    private function reader(string $name, string $path): CsvReader|XlsxReader
    {
        if (str_ends_with(strtolower($name), '.xlsx')) {
            return new XlsxReader;
        }

        return new CsvReader(new CsvOptions(FIELD_DELIMITER: $this->delimiter($path)));
    }

    /** Séparateur le plus fréquent sur la première ligne (Excel FR exporte en « ; »). */
    private function delimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $first = $handle === false ? '' : (string) fgets($handle);
        if ($handle !== false) {
            fclose($handle);
        }

        $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
