<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees sales (P2-04, QA2, QA3, D-A6). Owners, admins and members of the company: owners and
 * admins every pitch, a member the pitches of the projects they are on (the P2-02 rule), everyone
 * internal the buyer list. An external, and a partner company working on a shared project (setter
 * S7), get nothing of buyers or pitches, by any route, list or count. Pitches of an archived project
 * leave the board with it.
 */
final class Sales
{
    public function __construct(private readonly CurrentCompany $current, private readonly ProjectAccess $access) {}

    /** The company's own people only; never an external, never inside S7 or S8. */
    public function allowed(): bool
    {
        return $this->current->partnerGrant() === null && ! $this->current->readOnly() && $this->access->internal();
    }

    public function require(): void
    {
        if (! $this->allowed()) {
            throw new AuthorizationException;
        }
    }

    /** Owners and admins delete buyers (QA11). */
    public function deletesBuyers(): bool
    {
        return $this->allowed() && $this->access->manages();
    }

    /**
     * The pitches the person may see: of projects they see, live (not archived).
     *
     * @return Builder<Pitch>
     */
    public function pitches(): Builder
    {
        $this->require();

        return Pitch::query()->whereIn('pitches.project_id', $this->access->visible(Project::query())->select('projects.id'));
    }

    public function pitch(string $id): ?Pitch
    {
        return preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? $this->pitches()->whereKey($id)->first() : null;
    }

    public function buyer(string $id): ?Buyer
    {
        $this->require();

        return preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? Buyer::query()->whereKey($id)->first() : null;
    }

    /** A live project of the company the person sees, for a pitch; null otherwise (a shared project too). */
    public function project(string $id): ?Project
    {
        $this->require();

        return $this->access->find($id);
    }

    /**
     * Labels for activity rows (read now): a buyer by its platform, a pitch as "project → buyer".
     *
     * @param  list<string>  $buyerIds
     * @param  list<string>  $pitchIds
     * @return array{buyers: array<string, string>, pitches: array<string, string>}
     */
    public function labels(array $buyerIds, array $pitchIds): array
    {
        /** @var array<string, string> $buyers */
        $buyers = $buyerIds === [] ? [] : Buyer::query()->withTrashed()->whereIn('id', $buyerIds)->pluck('platform', 'id')->all();
        $pitches = [];
        if ($pitchIds !== []) {
            foreach (Pitch::query()->withTrashed()->whereIn('id', $pitchIds)->get(['id', 'project_id', 'buyer_id']) as $p) {
                $title = Project::query()->withTrashed()->whereKey($p->project_id)->value('title');
                $platform = Buyer::query()->withTrashed()->whereKey($p->buyer_id)->value('platform');
                $pitches[$p->id] = (is_string($title) ? $title : '?').' → '.(is_string($platform) ? $platform : '?');
            }
        }

        return ['buyers' => $buyers, 'pitches' => $pitches];
    }
}
