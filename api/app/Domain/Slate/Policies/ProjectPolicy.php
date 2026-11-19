<?php

namespace App\Domain\Slate\Policies;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Projects (P2-01, D3, D7; P2-02, D2–D5). Every ability on a project starts from ProjectAccess's
 * one rule (the person sees this project); externals only read. Changing a project needs it to be
 * live (not archived); the actions answer 409 project_archived for an archived one, after the policy.
 */
final class ProjectPolicy
{
    public function __construct(private readonly ProjectAccess $access, private readonly CurrentCompany $current) {}

    /** Everyone with a membership may ask; each sees the projects they are on (owners and admins: all). */
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Project $project): bool
    {
        if ($project->partnerGrant !== null) {
            return $this->partnerOn($project);
        }

        return $this->access->sees($project);
    }

    /** Owners, admins and members; the creator is put on the project (D3). */
    public function create(Authenticatable $user): bool
    {
        return $this->access->internal();
    }

    /** Edit fields, move the stage, tick the checklist, add and remove links: anyone internal on it. */
    public function update(Authenticatable $user, Project $project): bool
    {
        if ($project->partnerGrant !== null) {
            // D8, P11: a partner with edit changes fields, checklist, links, comments and the stage.
            return $this->partnerOn($project) && $project->partnerGrant->edits();
        }

        return $this->access->internal() && $this->access->sees($project);
    }

    /**
     * Upload, label, reorder and remove documents (P2-03, D7, Q16 = A): anyone internal on the project,
     * and a partner with edit (through setter S7); never an external or a read-only partner.
     */
    public function manageDocuments(Authenticatable $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * Remove a document (D7, Q6 = A): as manageDocuments; a partner only what its own people added.
     */
    public function removeDocument(Authenticatable $user, Project $project, ProjectDocument $document): bool
    {
        if (! $this->manageDocuments($user, $project)) {
            return false;
        }
        // P2-05 (QB5 = C): production documents (dailies, shooting plans) only by the owner company's owners and admins.
        if (in_array($document->collection, (array) config('prodmee.slate.documents.dated'), true)) {
            return $project->partnerGrant === null && $this->access->manages();
        }
        $grant = $project->partnerGrant;

        return $grant === null || $document->added_as_company_id === $grant->partnerCompanyId;
    }

    /**
     * Auto-fill (P2-03 D9, C3): the owner company's internal people on the project only; never a
     * partner (read or edit) or an external.
     */
    public function autofill(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->access->internal() && $this->access->sees($project);
    }

    /** Remove the cover (P2-03, D8): the owner company's people who manage documents; a partner sets one, never removes it. */
    public function removeCover(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->manageDocuments($user, $project);
    }

    /**
     * Share the project with a client (P2-04, QA4): owners, admins and members on the project;
     * never an external, never a partner company (setter S7 or a shared project).
     */
    public function share(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->access->internal() && $this->access->sees($project);
    }

    /**
     * Edit the budget plan (P2-05, QB2 = B): the owner company's internal people on the project; a
     * partner reads it, never edits it; an external never sees it.
     */
    public function editBudget(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->access->internal() && $this->access->sees($project);
    }

    /**
     * Add, edit and remove names on the talent shortlist (P2-05, QB1 = B): anyone internal on the
     * project, and a partner with edit through setter S7; never an external or a read partner.
     */
    public function editShortlist(Authenticatable $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * Add, edit and remove pre-production items (P2-05, QB3 = B, C4): anyone internal on the project,
     * and a partner with edit through setter S7 (never a cost: the controller refuses it, 403).
     */
    public function editPrepro(Authenticatable $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /** Set or change a pre-production cost (C4): the owner company's internal people only. */
    public function setPreproCost(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->update($user, $project);
    }

    /**
     * The distribution list and notify (P2-05, DB-5, DB-7 = A): the owner company's internal people on
     * the project; never a partner or an external.
     */
    public function manageDistribution(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->access->internal() && $this->access->sees($project);
    }

    /** Read and post internal comments: never an external (P3: the list answers 404 to them). */
    public function comment(Authenticatable $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /** Add and remove the project's people (D4). */
    public function managePeople(Authenticatable $user, Project $project): bool
    {
        return $this->access->manages() && $this->access->sees($project);
    }

    /** Invite partner companies, change their access, remove them: the owner's owners and admins (D7). */
    public function managePartners(Authenticatable $user, Project $project): bool
    {
        return $project->partnerGrant === null && $this->access->manages() && $this->access->sees($project);
    }

    /**
     * The partner side (D7 amendment b): see and decide invitations, leave, choose the partner's own
     * people. The partner company's owners and admins (outside setter S7, where the role is theirs).
     */
    public function coproduce(Authenticatable $user): bool
    {
        return $this->access->manages();
    }

    public function archive(Authenticatable $user, Project $project): bool
    {
        return $this->access->manages() && $this->access->sees($project);
    }

    public function restore(Authenticatable $user, Project $project): bool
    {
        return $this->archive($user, $project);
    }

    /** The author, or an owner or admin (P9 = A); internal and on the project either way. */
    public function deleteComment(Authenticatable $user, Project $project, ProjectComment $comment): bool
    {
        if ($project->partnerGrant !== null) {
            // D11: a partner with edit deletes its own comments only.
            return $this->comment($user, $project) && $comment->author_id === $user->getAuthIdentifier();
        }

        return $this->comment($user, $project)
            && ($comment->author_id === $user->getAuthIdentifier() || $this->access->manages());
    }

    /**
     * A shared project's grant belongs to the current request: its partner company is the current
     * one, or setter S7 runs under that very grant (C1). Never from a role.
     */
    private function partnerOn(Project $project): bool
    {
        $grant = $project->partnerGrant;
        if ($grant === null) {
            return false;
        }
        $inside = $this->current->partnerGrant();

        return $inside !== null ? $inside->grantId === $grant->grantId : $this->current->id() === $grant->partnerCompanyId;
    }
}
