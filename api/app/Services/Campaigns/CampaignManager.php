<?php

namespace App\Services\Campaigns;

use App\Domain\Campaign\CampaignLifecycle;
use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\CampaignTransition;
use App\Exceptions\Http\ProblemException;
use App\Models\Campaign;
use App\Models\QuestionnaireVersion;
use App\Models\Team;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Campagnes (US-3.3) : création, réglages, transitions, suppression d'un brouillon.
 *
 * Concurrence : chaque écriture est un `UPDATE … WHERE version = ?` (compare-and-set) dans une
 * transaction courte ; une version périmée → 412, jamais d'écrasement silencieux.
 */
class CampaignManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>|null  $teamUlids
     */
    public function create(User $actor, array $values, ?array $teamUlids): Campaign
    {
        return DB::transaction(function () use ($actor, $values, $teamUlids): Campaign {
            $campaign = new Campaign($values);
            $campaign->forceFill(['status' => CampaignStatus::Draft, 'version' => 1, 'created_by' => $actor->id])->save();
            $campaign->teams()->sync($this->teamIds($teamUlids ?? []));

            $this->audit->record('campaign.created', target: $campaign, actor: $actor);

            return $campaign;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>|null  $teamUlids
     */
    public function update(User $actor, Campaign $campaign, array $values, ?array $teamUlids, int $version): Campaign
    {
        return DB::transaction(function () use ($actor, $campaign, $values, $teamUlids, $version): Campaign {
            $locked = $this->lockAtVersion($campaign, $version);

            if (! $locked->status->isEditable()) {
                throw ProblemException::campaignClosed();
            }

            $before = $locked->only(array_keys($values));
            $locked->fill($values);
            $locked->forceFill(['version' => $locked->version + 1])->save();

            if ($teamUlids !== null) {
                $locked->teams()->sync($this->teamIds($teamUlids));
            }

            $this->audit->record('campaign.updated', target: $locked, changes: ['before' => $before, 'after' => $locked->only(array_keys($values))], actor: $actor);

            return $locked;
        });
    }

    public function transition(User $actor, Campaign $campaign, CampaignTransition $transition, int $version): Campaign
    {
        return DB::transaction(function () use ($actor, $campaign, $transition, $version): Campaign {
            $locked = $this->lockAtVersion($campaign, $version);
            $from = $locked->status;
            $target = CampaignLifecycle::target($from, $transition) ?? throw ProblemException::invalidCampaignTransition($from, $transition);

            if ($target === CampaignStatus::Active) {
                $missing = CampaignLifecycle::missingToRun(
                    QuestionnaireVersion::query()->whereKey($locked->questionnaire_version_id)->where('status', QuestionnaireVersion::PUBLISHED)->exists(),
                    $locked->teams()->count(),
                );
                if ($missing !== []) {
                    throw ProblemException::campaignNotReady($missing);
                }
            }

            $locked->forceFill([
                'status' => $target,
                'version' => $locked->version + 1,
                'activated_at' => $target === CampaignStatus::Active ? ($locked->activated_at ?? now()) : $locked->activated_at,
                'completed_at' => $target === CampaignStatus::Completed ? now() : $locked->completed_at,
            ])->save();

            $this->audit->record("campaign.{$transition->value}", target: $locked, metadata: ['from' => $from->value, 'to' => $target->value], actor: $actor);

            return $locked;
        });
    }

    public function delete(User $actor, Campaign $campaign): void
    {
        DB::transaction(function () use ($actor, $campaign): void {
            /** @var Campaign $locked */
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CampaignStatus::Draft) {
                throw ProblemException::campaignAlreadyLaunched();
            }

            $this->audit->record('campaign.deleted', target: $locked, metadata: ['name' => $locked->name], actor: $actor);
            $locked->delete();
        });
    }

    /**
     * Verrou de la ligne + compare-and-set sur la version lue par l'utilisateur.
     */
    private function lockAtVersion(Campaign $campaign, int $version): Campaign
    {
        /** @var Campaign $locked */
        $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

        if ($locked->version !== $version) {
            throw ProblemException::campaignModified($locked->version);
        }

        return $locked;
    }

    /**
     * @param  list<string>  $ulids
     * @return list<int>
     */
    private function teamIds(array $ulids): array
    {
        /** @var list<int> */
        return Team::query()->whereIn('ulid', $ulids)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
