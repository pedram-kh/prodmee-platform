<?php

namespace App\Domain\Platform\Services;

/**
 * Every recorded event (P1-05, D3), the table(s) it goes to and the properties it may carry.
 * Properties are codes, ids, numbers and booleans only: never a name, an email, a token or free
 * text, so an activity row never needs rewriting when a person is erased (D2).
 *
 * A property rule is one of: 'enum:a,b,c' · 'list:a,b,c' (a list of those values) · 'int' · 'bool' · 'uuid' (an id, P1-07).
 */
enum ActivityEvent: string
{
    case SignedIn = 'auth.signed_in';
    case SignInFailed = 'auth.sign_in_failed';
    case Locked = 'auth.locked';
    case SignedOut = 'auth.signed_out';
    case AccountDisabled = 'auth.disabled';
    case CompanyCreated = 'company.created';
    case CompanySettingsChanged = 'company.settings_changed';
    case CompanyLogoChanged = 'company.logo_changed';
    case InvitationCreated = 'invitation.created';
    case InvitationResent = 'invitation.resent';
    case InvitationRevoked = 'invitation.revoked';
    case InvitationAccepted = 'invitation.accepted';
    case MemberRoleChanged = 'member.role_changed';
    case MemberDisabled = 'member.disabled';
    case MemberEnabled = 'member.enabled';
    case ProfileVisibilityChanged = 'profile.visibility_changed';
    case FlagChanged = 'flag.changed';
    case CompanyAiKeySet = 'company.ai_key_set';
    case CompanyAiKeyRemoved = 'company.ai_key_removed';
    case SicalaToolProposed = 'sicala.tool_proposed';
    case SicalaToolConfirmed = 'sicala.tool_confirmed';
    case SicalaToolExecuted = 'sicala.tool_executed';
    case SicalaToolRejected = 'sicala.tool_rejected';
    case SicalaToolFailed = 'sicala.tool_failed';
    // P1-07: the platform-admin second factor, the console, account security.
    case SecondFactorEnrolled = 'second_factor.enrolled';
    case SecondFactorFailed = 'second_factor.failed';
    case SecondFactorLocked = 'second_factor.locked';
    case SecondFactorReset = 'second_factor.reset';
    // Staging S-03 (R8b): an operator opened a platform admin's enrolment (24 hours, or no expiry).
    case SecondFactorEnrolmentOpened = 'second_factor.enrolment_opened';
    case CompanySuspended = 'company.suspended';
    case CompanyReactivated = 'company.reactivated';
    case AccountEnabled = 'auth.enabled';
    case DeviceSignedOut = 'auth.device_signed_out';
    case MemberLeft = 'member.left';
    // P2-02: a membership added by company:add-member (seeds and tests only).
    case MemberAdded = 'member.added';
    // P2-01: projects (the Slate). Ids and codes only; the project's title is read when shown.
    case ProjectCreated = 'project.created';
    case ProjectUpdated = 'project.updated';
    case ProjectStageChanged = 'project.stage_changed';
    case ProjectArchived = 'project.archived';
    case ProjectRestored = 'project.restored';
    case ProjectChecklistChanged = 'project.checklist_changed';
    case ProjectCommentDeleted = 'project.comment_deleted';
    case ProjectLinkAdded = 'project.link_added';
    case ProjectLinkRemoved = 'project.link_removed';
    // P2-03 (D15): documents and the cover; downloads are not recorded.
    case ProjectDocumentAdded = 'project.document_added';
    case ProjectDocumentRemoved = 'project.document_removed';
    case ProjectDocumentRelabelled = 'project.document_relabelled';
    case ProjectDocumentsReordered = 'project.documents_reordered';
    case ProjectCoverSet = 'project.cover_set';
    case ProjectCoverRemoved = 'project.cover_removed';
    // P2-02 (D4): a person put on or taken off a project; `person` is their user id.
    case ProjectPersonAdded = 'project.person_added';
    case ProjectPersonRemoved = 'project.person_removed';
    // CH-008: groups (subject the group; a person's rows: the person) and a group on a project
    // (subject the project; `group` its id).
    case GroupCreated = 'group.created';
    case GroupRenamed = 'group.renamed';
    case GroupRemoved = 'group.removed';
    case GroupMemberAdded = 'group.member_added';
    case GroupMemberRemoved = 'group.member_removed';
    case ProjectGroupAdded = 'project.group_added';
    case ProjectGroupRemoved = 'project.group_removed';
    // CH-010 (P5 = A): tasks (subject the task).
    case TaskCreated = 'task.created';
    case TaskUpdated = 'task.updated';
    case TaskStatusChanged = 'task.status_changed';
    case TaskReassigned = 'task.reassigned';
    case TaskDeleted = 'task.deleted';
    case TaskCommentDeleted = 'task.comment_deleted';
    // CH-010 (P5 = A, K1): a project's events only (subject the event); a personal event is never
    // in the company log.
    case EventCreated = 'event.created';
    case EventUpdated = 'event.updated';
    case EventDeleted = 'event.deleted';
    case EventInvited = 'event.invited';
    // P2-02 half 2 (D7, D8): partnerships. In the owner's log the subject is the project; in the
    // partner's log the partnership (the partner cannot read the owner's project title there).
    case ProjectPartnerInvited = 'project.partner_invited';
    case ProjectPartnerAccessChanged = 'project.partner_access_changed';
    case ProjectPartnerRemoved = 'project.partner_removed';
    case ProjectPartnerAccepted = 'project.partner_accepted';
    case ProjectPartnerDeclined = 'project.partner_declined';
    case ProjectPartnerLeft = 'project.partner_left';
    // D7 amendment (a): a code that matched no company (no code stored).
    case ProjectPartnerCodeFailed = 'project.partner_code_failed';
    // P19 = A: the partner's own people on a shared project, in the partner's log only.
    case ProjectPartnerPersonAdded = 'project.partner_person_added';
    case ProjectPartnerPersonRemoved = 'project.partner_person_removed';
    case CompanyPartnerCodeRotated = 'company.partner_code_rotated';
    // P2-04 (DA-T13): buyers and pitches. Ids only; names are read when the log is shown.
    case BuyerCreated = 'buyer.created';
    case BuyerUpdated = 'buyer.updated';
    case BuyerDeleted = 'buyer.deleted';
    case PitchCreated = 'pitch.created';
    case PitchUpdated = 'pitch.updated';
    case PitchStatusChanged = 'pitch.status_changed';
    case PitchDeleted = 'pitch.deleted';
    // P2-04 (DA-T13): a project's share link. Never the token; views are a counter, not activity.
    case ProjectShareLinkCreated = 'project.share_link_created';
    case ProjectShareLinkChanged = 'project.share_link_changed';
    case ProjectShareLinkRegenerated = 'project.share_link_regenerated';
    case ProjectShareLinkRevoked = 'project.share_link_revoked';
    // P2-05 (DB-12): a project's depth. The kind of change, a list or a collection, and counts; never a name, an email or an amount.
    case ProjectBudgetChanged = 'project.budget_changed';
    // P2-05 (D-B6): a platform admin set a company's storage quota (0 = the platform default).
    case CompanyStorageQuotaChanged = 'company.storage_quota_changed';
    case ProjectShortlistChanged = 'project.shortlist_changed';
    case ProjectPreproChanged = 'project.prepro_changed';
    case ProjectDistributionChanged = 'project.distribution_changed';
    case ProjectNotifyOpened = 'project.notify_opened';
    case ProjectDocumentPinned = 'project.document_pinned';
    case ProjectMediaLinkAdded = 'project.media_link_added';
    case ProjectMediaLinkRemoved = 'project.media_link_removed';
    // P2-04 (DA-T13): showcases. Never the token; views are a counter, not activity.
    case ShowcaseCreated = 'showcase.created';
    case ShowcaseUpdated = 'showcase.updated';
    case ShowcaseRegenerated = 'showcase.regenerated';
    case ShowcaseDeleted = 'showcase.deleted';
    // P2-01 (C7): a company's own formats and genres. Kind and id only, never the name.
    case SlateOptionCreated = 'slate.option_created';
    case SlateOptionRenamed = 'slate.option_renamed';
    case SlateOptionHidden = 'slate.option_hidden';
    case SlateOptionShown = 'slate.option_shown';
    case SlateOptionDeleted = 'slate.option_deleted';
    // P3: the greenlight committee (subject the project; the committee's rows: the person). Codes,
    // counts and ids only; never an intake answer, a note or a vote's reason.
    case GreenlightStarted = 'greenlight.started';
    // CH-011 X8b: a pipeline started by mistake, cancelled while still empty at Submission.
    case GreenlightCancelled = 'greenlight.cancelled';
    case GreenlightIntakeChanged = 'greenlight.intake_changed';
    case GreenlightManagerSet = 'greenlight.manager_set';
    case GreenlightApproverAdded = 'greenlight.approver_added';
    case GreenlightApproverRemoved = 'greenlight.approver_removed';
    case GreenlightSubmitted = 'greenlight.submitted';
    case GreenlightVoted = 'greenlight.voted';
    case GreenlightDecided = 'greenlight.decided';
    case GreenlightQuadrantChanged = 'greenlight.quadrant_changed';
    case GreenlightQuadrantDocumentAdded = 'greenlight.quadrant_document_added';
    case GreenlightQuadrantDocumentRemoved = 'greenlight.quadrant_document_removed';
    case GreenlightChecklistChanged = 'greenlight.checklist_changed';
    case GreenlightSent = 'greenlight.sent';
    case GreenlightNeedsDevelopment = 'greenlight.needs_development';
    case GreenlightReopened = 'greenlight.reopened';
    case GreenlightReconsidered = 'greenlight.reconsidered';
    case GreenlightNoteAdded = 'greenlight.note_added';
    case GreenlightNoteEdited = 'greenlight.note_edited';
    case GreenlightNoteDeleted = 'greenlight.note_deleted';
    case GreenlightCommitteeAdded = 'greenlight.committee_added';
    case GreenlightCommitteeRemoved = 'greenlight.committee_removed';

    // P4 (content, run 1): sign-up and the writer's own acts in their account log (subject: the
    // story id in `story`); a platform admin's unpublish and republish also on the platform.
    case SignedUp = 'auth.signed_up';
    case WriterCreated = 'writer.created';
    case WriterUpdated = 'writer.updated';
    case StoryCreated = 'story.created';
    case StoryUpdated = 'story.updated';
    case StoryPublished = 'story.published';
    case StoryWithdrawn = 'story.withdrawn';
    case StoryDocumentAdded = 'story.document_added';
    case StoryDocumentChanged = 'story.document_changed';
    case StoryDocumentRemoved = 'story.document_removed';
    case StoryUnpublished = 'story.unpublished';
    case StoryRepublished = 'story.republished';

    // P4 run 2: access and deals. A producer's acts in its company log; the writer's answers in the
    // offer's or request's company log (inside setter S10) and in the writer's account log; Prodmee's
    // pause and return of an offer in the company log. Ids only (story, offer, request, company).
    case AccessRequested = 'content.access_requested';
    case AccessGranted = 'content.access_granted';
    case AccessDeclined = 'content.access_declined';
    case AccessRevoked = 'content.access_revoked';
    case OfferMade = 'content.offer_made';
    case OfferRevised = 'content.offer_revised';
    case OfferWithdrawn = 'content.offer_withdrawn';
    case OfferCountered = 'content.offer_countered';
    case OfferAccepted = 'content.offer_accepted';
    case OfferDeclined = 'content.offer_declined';
    case OfferFrozen = 'content.offer_frozen';
    case OfferResumed = 'content.offer_resumed';

    // P4 run 3 (V4): a platform admin's changes to the formats and genres writers choose from, on
    // the platform log (subject: the option's row; the reorder has none). Never a name: ids and the kind.
    case ContentListOptionAdded = 'content_list.option_added';
    case ContentListOptionRenamed = 'content_list.option_renamed';
    case ContentListOptionHidden = 'content_list.option_hidden';
    case ContentListOptionShown = 'content_list.option_shown';
    case ContentListReordered = 'content_list.reordered';

    private const ROLES = 'enum:owner,admin,member,external';

    /** The greenlight's voting stages (P3). */
    private const GREENLIGHT_VOTING = 'enum:initial,gutcheck,quadrant,committee';

    /** A project document's collection (P2-03; P2-05 the depth collections). */
    private const DOCUMENT_COLLECTIONS = 'enum:pitch_deck,scripts,bible,budget,general,prepro_breakdown,prepro_schedule,prepro_permits,prepro_contracts,dailies,shooting_plans,post,delivery,greenlight';

    private const TOOLS = 'enum:get_my_profile,list_team_members,update_my_profile,invite_member,search_projects,get_project,create_project,update_project,move_project_stage,set_checklist_item,add_project_comment,add_project_link,add_project_people,remove_project_person,place_file,set_project_cover,add_buyer,create_pitch,update_pitch_status,add_budget_line,add_talent_candidate,set_talent_status,add_distribution_contact,open_page,get_greenlight,list_greenlights,start_greenlight,set_greenlight_intake,set_greenlight_manager,name_greenlight_approver,submit_greenlight,cast_greenlight_vote,close_greenlight_vote,score_greenlight_quadrant,set_greenlight_checklist_item,send_greenlight_to_committee,mark_greenlight_needs_development,reopen_greenlight,reconsider_greenlight,add_greenlight_note,search_tasks,create_task,complete_task,delete_task,list_events,create_event,content_my_stories,content_my_offers,content_propose_story_edit,content_propose_visibility,content_open,content_search_stories,content_open_story,content_request_access,content_make_offer';

    /** The fields of a project a person edits, by their activity names (P2-01). */
    private const PROJECT_FIELDS = 'list:title,format,genre,origin,budget_tier,language,episodes,territory,logline,tagline,concept,why_now,references,participants,packaging,notes,production_type';

    /** @return list<'company'|'account'|'platform'> */
    public function tables(): array
    {
        return match ($this) {
            self::SignedIn, self::SignInFailed, self::Locked, self::SignedOut,
            self::ProfileVisibilityChanged, self::SecondFactorEnrolled, self::SecondFactorFailed,
            self::SecondFactorLocked, self::DeviceSignedOut => ['account'],
            self::SignedUp, self::WriterCreated, self::WriterUpdated, self::StoryCreated, self::StoryUpdated,
            self::StoryPublished, self::StoryWithdrawn, self::StoryDocumentAdded, self::StoryDocumentChanged,
            self::StoryDocumentRemoved => ['account'],
            self::StoryUnpublished, self::StoryRepublished => ['account', 'platform'],
            self::ContentListOptionAdded, self::ContentListOptionRenamed, self::ContentListOptionHidden,
            self::ContentListOptionShown, self::ContentListReordered => ['platform'],
            self::AccessRequested, self::OfferMade, self::OfferRevised, self::OfferWithdrawn, self::OfferFrozen, self::OfferResumed => ['company'],
            self::AccessGranted, self::AccessDeclined, self::AccessRevoked, self::OfferCountered, self::OfferAccepted, self::OfferDeclined => ['company', 'account'],
            // Done by a platform admin, also recorded on the platform (P1-07, D4).
            self::AccountDisabled, self::AccountEnabled, self::SecondFactorReset, self::SecondFactorEnrolmentOpened => ['account', 'platform'],
            self::CompanyCreated, self::CompanySuspended, self::CompanyReactivated => ['company', 'platform'],
            self::FlagChanged => ['company', 'platform'],
            self::CompanyStorageQuotaChanged => ['company', 'platform'],
            // A tool run is recorded where its conversation lives: a company's or the person's own (P1-06 D4).
            self::SicalaToolProposed, self::SicalaToolConfirmed, self::SicalaToolExecuted, self::SicalaToolRejected, self::SicalaToolFailed => ['company', 'account'],
            default => ['company'],
        };
    }

    /** @return array<string, string> property => rule */
    public function properties(): array
    {
        return match ($this) {
            self::SignInFailed => ['reason' => 'enum:wrong_code,expired,already_used,code_not_valid'],
            // The sign-in's token (P1-07, TD-032): history shows its device and country while it exists.
            // CH-005 (R4e): `method` is present only for the staging fixed code.
            self::SignedIn => ['token_id' => 'uuid', 'method' => 'enum:fixed_code'],
            // P4: `method` only for the staging fixed code (Clearance P1).
            self::SignedUp => ['token_id' => 'uuid', 'method' => 'enum:fixed_code'],
            self::ContentListOptionAdded, self::ContentListOptionHidden, self::ContentListOptionShown, self::ContentListReordered => ['kind' => 'enum:format,genre'],
            self::ContentListOptionRenamed => ['kind' => 'enum:format,genre', 'fields' => 'list:name_en,name_es'],
            self::WriterCreated => ['via' => 'enum:signup,profile,command'],
            self::WriterUpdated => ['fields' => 'list:pen_name,representation,status'],
            self::StoryCreated, self::StoryPublished, self::StoryWithdrawn, self::StoryUnpublished, self::StoryRepublished => ['story' => 'uuid'],
            self::StoryUpdated => ['story' => 'uuid', 'fields' => 'list:title,format,genre,language,logline,tagline,concept,why_now,references,production_stage'],
            self::StoryDocumentAdded, self::StoryDocumentRemoved => ['story' => 'uuid', 'kind' => 'enum:one_pager,deck,bible,script,treatment,sample,video,other'],
            self::StoryDocumentChanged => ['story' => 'uuid', 'fields' => 'list:name,kind,visibility,position'],
            self::AccessRequested, self::AccessGranted, self::AccessDeclined, self::AccessRevoked => ['story' => 'uuid', 'request' => 'uuid', 'company' => 'uuid'],
            self::OfferMade => ['story' => 'uuid', 'offer' => 'uuid', 'deal_type' => 'enum:option,buyout,shopping,development,writing_fee,profit_share', 'exclusive' => 'bool'],
            self::OfferRevised, self::OfferWithdrawn, self::OfferCountered, self::OfferDeclined => ['story' => 'uuid', 'offer' => 'uuid', 'company' => 'uuid'],
            self::OfferAccepted => ['story' => 'uuid', 'offer' => 'uuid', 'company' => 'uuid', 'project' => 'uuid'],
            self::OfferFrozen, self::OfferResumed => ['story' => 'uuid', 'offer' => 'uuid', 'reason' => 'enum:optioned,unpublished,withdrawn'],
            self::AccountDisabled => ['tokens_revoked' => 'int'],
            self::SecondFactorFailed => ['method' => 'enum:code,recovery'],
            self::SecondFactorEnrolmentOpened => ['expiry' => 'enum:hours,none'],
            self::DeviceSignedOut => ['scope' => 'enum:one,others', 'count' => 'int'],
            self::CompanySettingsChanged => ['fields' => 'list:name,default_locale,default_currency,ai_model,ai_monthly_cap,calendar_feeds_allowed'],
            self::CompanyLogoChanged => ['change' => 'enum:set,removed'],
            self::InvitationCreated, self::InvitationResent, self::InvitationRevoked, self::InvitationAccepted, self::MemberAdded => ['role' => self::ROLES],
            self::MemberRoleChanged => ['from' => self::ROLES, 'to' => self::ROLES],
            self::ProfileVisibilityChanged => ['from' => 'enum:public,connections,private', 'to' => 'enum:public,connections,private'],
            self::FlagChanged => ['flag' => 'enum:mail.outbound,sicala.enabled,sicala.show_costs,signup.open,content.enabled', 'from' => 'bool', 'to' => 'bool'],
            // Tool names and statuses only: never an argument value or conversation text (C3).
            self::SicalaToolProposed, self::SicalaToolConfirmed, self::SicalaToolExecuted => ['tool' => self::TOOLS],
            self::SicalaToolRejected, self::SicalaToolFailed => ['tool' => self::TOOLS, 'reason' => 'enum:superseded,expired,policy,invalid,error,person'],
            self::ProjectUpdated => ['fields' => self::PROJECT_FIELDS],
            self::ProjectShareLinkChanged => ['fields' => 'list:share_documents,expires_at'],
            self::ShowcaseUpdated => ['fields' => 'list:title,note,projects,share_documents,expires_at'],
            self::ProjectPersonAdded, self::ProjectPersonRemoved => ['person' => 'uuid'],
            self::GroupMemberAdded, self::GroupMemberRemoved => ['person' => 'uuid'],
            self::ProjectGroupAdded, self::ProjectGroupRemoved => ['group' => 'uuid'],
            self::TaskUpdated => ['fields' => 'list:title,description,due_on,priority,project'],
            self::TaskStatusChanged => ['from' => 'enum:todo,in_progress,review,done', 'to' => 'enum:todo,in_progress,review,done'],
            self::TaskReassigned => ['person' => 'uuid'],
            self::EventInvited => ['count' => 'int'],
            self::ProjectPartnerInvited => ['partnership' => 'uuid', 'access' => 'enum:read,edit'],
            self::ProjectPartnerAccessChanged => ['partnership' => 'uuid', 'from' => 'enum:read,edit', 'to' => 'enum:read,edit'],
            self::ProjectPartnerRemoved, self::ProjectPartnerAccepted, self::ProjectPartnerDeclined, self::ProjectPartnerLeft => ['partnership' => 'uuid'],
            self::ProjectPartnerPersonAdded, self::ProjectPartnerPersonRemoved => ['partnership' => 'uuid', 'person' => 'uuid'],
            self::ProjectStageChanged => ['from' => self::slateEnum('stages'), 'to' => self::slateEnum('stages')],
            self::PitchStatusChanged => ['from' => 'enum:preparing,sent,in_review,negotiation,closed,passed', 'to' => 'enum:preparing,sent,in_review,negotiation,closed,passed'],
            self::ProjectDocumentAdded, self::ProjectDocumentRemoved, self::ProjectDocumentRelabelled, self::ProjectDocumentsReordered => ['collection' => self::DOCUMENT_COLLECTIONS],
            self::CompanyStorageQuotaChanged => ['gigabytes' => 'int'],
            self::ProjectBudgetChanged => ['change' => 'enum:currency,standard_loaded,category_added,category_renamed,category_removed,item_added,item_changed,item_removed'],
            self::ProjectMediaLinkAdded, self::ProjectMediaLinkRemoved => ['collection' => 'enum:post,delivery'],
            self::ProjectDocumentPinned => ['collection' => self::DOCUMENT_COLLECTIONS, 'pinned' => 'bool'],
            self::ProjectDistributionChanged => ['change' => 'enum:added,updated,removed'],
            self::ProjectNotifyOpened => ['group' => 'enum:cast,crew,other,all', 'count' => 'int'],
            self::ProjectPreproChanged => ['list' => 'enum:cast,crew,locations,equipment', 'change' => 'enum:added,updated,removed'],
            self::ProjectShortlistChanged => ['category' => 'enum:director,cast,producer', 'change' => 'enum:added,updated,status,removed'],
            self::ProjectChecklistChanged => ['item' => self::slateEnum('checklist'), 'done' => 'bool'],
            self::GreenlightIntakeChanged => ['fields' => self::greenlightIntakeFields()],
            self::GreenlightApproverAdded, self::GreenlightApproverRemoved => ['stage' => 'enum:initial,gutcheck', 'person' => 'uuid'],
            self::GreenlightVoted => ['stage' => self::GREENLIGHT_VOTING, 'round' => 'int', 'value' => 'enum:yes,no,abstain'],
            self::GreenlightDecided => ['stage' => self::GREENLIGHT_VOTING, 'round' => 'int', 'outcome' => 'enum:approved,greenlit,passed', 'yes' => 'int', 'no' => 'int', 'abstain' => 'int', 'closed_early' => 'bool'],
            self::GreenlightQuadrantChanged, self::GreenlightQuadrantDocumentAdded, self::GreenlightQuadrantDocumentRemoved => ['quadrant' => 'enum:creative,finance,production,business'],
            self::GreenlightChecklistChanged => ['item' => 'int'],
            self::GreenlightReopened => ['round' => 'int'],
            self::GreenlightReconsidered => ['stage' => self::GREENLIGHT_VOTING, 'round' => 'int'],
            self::GreenlightCommitteeAdded, self::GreenlightCommitteeRemoved => ['person' => 'uuid'],
            self::SlateOptionCreated, self::SlateOptionRenamed, self::SlateOptionHidden, self::SlateOptionShown, self::SlateOptionDeleted => ['kind' => 'enum:format,genre'],
            default => [],
        };
    }

    /** The intake form's keys and the documents-provided list, as a list rule (P3). */
    private static function greenlightIntakeFields(): string
    {
        $intake = config('prodmee.greenlight.intake');
        $keys = [];
        foreach (['business', 'business_text', 'finance', 'finance_text'] as $group) {
            $keys = [...$keys, ...(is_array($intake) && is_array($intake[$group] ?? null) ? $intake[$group] : [])];
        }

        return 'list:'.implode(',', [...array_filter($keys, 'is_string'), 'documents_provided']);
    }

    /** A Slate list from config/prodmee/slate.php as an enum rule (stages, or the checklist's item keys). */
    private static function slateEnum(string $list): string
    {
        $values = config("prodmee.slate.$list");
        if ($list === 'checklist' && is_array($values)) {
            $values = array_merge(...array_values(array_filter($values, 'is_array')));
        }

        return 'enum:'.implode(',', array_filter(is_array($values) ? $values : [], 'is_string'));
    }

    /** @return list<string> event codes recorded in this table, for filters */
    public static function codesFor(string $table): array
    {
        return array_values(array_map(
            fn (self $e) => $e->value,
            array_filter(self::cases(), fn (self $e) => in_array($table, $e->tables(), true)),
        ));
    }
}
