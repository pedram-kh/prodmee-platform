import type { ActivityEntryResource } from '@/api/generated/prodmee'

type T = (key: string, values?: Record<string, unknown>) => string

/** Event codes recorded in a company's activity (the API's ActivityEvent::codesFor('company')). */
export const COMPANY_EVENTS = [
  'company.created',
  'company.settings_changed',
  'company.logo_changed',
  'invitation.created',
  'invitation.resent',
  'invitation.revoked',
  'invitation.accepted',
  'member.role_changed',
  'member.disabled',
  'member.enabled',
  'flag.changed',
  'company.ai_key_set',
  'company.ai_key_removed',
  'sicala.tool_proposed',
  'sicala.tool_confirmed',
  'sicala.tool_executed',
  'sicala.tool_rejected',
  'sicala.tool_failed',
  'company.suspended',
  'company.reactivated',
  'member.left',
  'member.added',
  'project.created',
  'project.updated',
  'project.stage_changed',
  'project.archived',
  'project.restored',
  'project.checklist_changed',
  'project.comment_deleted',
  'project.link_added',
  'project.link_removed',
  'project.person_added',
  'project.person_removed',
  'group.created',
  'group.renamed',
  'group.removed',
  'group.member_added',
  'group.member_removed',
  'project.group_added',
  'project.group_removed',
  'project.partner_invited',
  'project.partner_access_changed',
  'project.partner_removed',
  'project.partner_accepted',
  'project.partner_declined',
  'project.partner_left',
  'project.partner_code_failed',
  'project.partner_person_added',
  'project.partner_person_removed',
  'project.document_added',
  'project.document_removed',
  'project.document_relabelled',
  'project.documents_reordered',
  'project.cover_set',
  'project.cover_removed',
  'company.partner_code_rotated',
  'slate.option_created',
  'slate.option_renamed',
  'slate.option_hidden',
  'slate.option_shown',
  'slate.option_deleted',
  'buyer.created',
  'buyer.updated',
  'buyer.deleted',
  'pitch.created',
  'pitch.updated',
  'pitch.status_changed',
  'pitch.deleted',
  'project.share_link_created',
  'project.share_link_changed',
  'project.share_link_regenerated',
  'project.share_link_revoked',
  'showcase.created',
  'showcase.updated',
  'showcase.regenerated',
  'showcase.deleted',
  'project.budget_changed',
  'project.shortlist_changed',
  'project.prepro_changed',
  'project.document_pinned',
  'project.media_link_added',
  'project.media_link_removed',
  'company.storage_quota_changed',
  'project.distribution_changed',
  'project.notify_opened',
  // P3: the greenlight committee.
  'greenlight.started',
  'greenlight.cancelled',
  'greenlight.intake_changed',
  'greenlight.manager_set',
  'greenlight.approver_added',
  'greenlight.approver_removed',
  'greenlight.submitted',
  'greenlight.voted',
  'greenlight.decided',
  'greenlight.quadrant_changed',
  'greenlight.quadrant_document_added',
  'greenlight.quadrant_document_removed',
  'greenlight.checklist_changed',
  'greenlight.sent',
  'greenlight.needs_development',
  'greenlight.reopened',
  'greenlight.reconsidered',
  'greenlight.note_added',
  'greenlight.note_edited',
  'greenlight.note_deleted',
  'greenlight.committee_added',
  'greenlight.committee_removed',
  // CH-010: tasks.
  'task.created',
  'task.updated',
  'task.status_changed',
  'task.reassigned',
  'task.deleted',
  'task.comment_deleted',
  // CH-010 part B: a project's events (a personal event is never logged, K1).
  'event.created',
  'event.updated',
  'event.deleted',
  'event.invited',
  // P4 run 2: access requests and deals on content (the producer's acts, the writer's answers
  // echoed into the company's log, Prodmee's pause and return of an offer).
  'content.access_requested',
  'content.access_granted',
  'content.access_declined',
  'content.access_revoked',
  'content.offer_made',
  'content.offer_revised',
  'content.offer_withdrawn',
  'content.offer_countered',
  'content.offer_accepted',
  'content.offer_declined',
  'content.offer_frozen',
  'content.offer_resumed',
] as const

/**
 * P4 (content, runs 1 and 2): the events of a writer's own account log (sign-up, the persona, stories and
 * their materials) and a platform admin's unpublish and republish (also on the platform). Each has
 * a name in `activity.eventNames` (EN and ES).
 */
export const CONTENT_EVENTS = [
  'auth.signed_up',
  'writer.created',
  'writer.updated',
  'story.created',
  'story.updated',
  'story.published',
  'story.withdrawn',
  'story.document_added',
  'story.document_changed',
  'story.document_removed',
  'story.unpublished',
  'story.republished',
  // P4 run 2: the writer's answers to access requests and offers (also in the company's log).
  'content.access_granted',
  'content.access_declined',
  'content.access_revoked',
  'content.offer_countered',
  'content.offer_accepted',
  'content.offer_declined',
] as const

/** The sentence for an activity row, in the current language; names were resolved by the API. */
export function activityText(e: ActivityEntryResource, t: T): string {
  const p = e.properties as Record<string, unknown>
  // A stage move's from and to are stage codes (P2-01); a role change's are roles.
  const stageMove = e.event === 'project.stage_changed'
  // P2-04: a pitch's status move.
  const pitchMove = e.event === 'pitch.status_changed'
  // CH-010: a task's status move.
  const taskMove = e.event === 'task.status_changed'
  const role = (code: unknown) =>
    typeof code !== 'string'
      ? ''
      : stageMove
        ? t(`slate.stage.${code}`)
        : pitchMove
          ? t(`sales.status.${code}`)
          : taskMove
            ? t(`tasks.status.${code}`)
            : t(`roles.${code}`)
  const fields = Array.isArray(p['fields'])
    ? (p['fields'] as string[]).map((f) => t(`activity.fields.${f}`)).join(', ')
    : ''
  return t(`activity.events.${e.event}`, {
    actor: e.actor?.name ?? t('activity.system'),
    // P2-02 half 2 walk G2: a partner's row about a partnership no longer pending or active.
    subject:
      e.subject?.label ??
      (e.subject?.type === 'partnership' ? t('activity.noLongerShared') : t('activity.someone')),
    // P2-02 walk F3: the person a project row is about, named by the API at read time.
    person: e.person?.name ?? t('activity.someone'),
    role: role(p['role']),
    from: role(p['from']),
    to: role(p['to']),
    fields,
    change:
      typeof p['change'] !== 'string'
        ? ''
        : // P2-05: the kind of change to a project's depth (DB-12); otherwise a logo change.
          e.event === 'project.budget_changed'
          ? t(`activity.budgetChanges.${p['change']}`)
          : e.event === 'project.shortlist_changed'
            ? t(`activity.shortlistChanges.${p['change']}`, {
                category:
                  typeof p['category'] === 'string'
                    ? t(`shortlist.categories.${p['category']}`)
                    : '',
              })
            : e.event === 'project.distribution_changed'
              ? t(`activity.distributionChanges.${p['change']}`)
              : e.event === 'project.prepro_changed'
                ? t(`activity.preproChanges.${p['change']}`, {
                    list: typeof p['list'] === 'string' ? t(`prepro.lists.${p['list']}`) : '',
                  })
                : t(`activity.logo.${p['change']}`),
    flag: typeof p['flag'] === 'string' ? p['flag'] : '',
    state: p['to'] === true ? t('activity.on') : t('activity.off'),
    tool: typeof p['tool'] === 'string' ? t(`activity.tools.${p['tool']}`) : '',
    reason: typeof p['reason'] === 'string' ? t(`activity.reasons.${p['reason']}`) : '',
    // P2-01: a checklist tick, and a company format or genre (its name is the subject).
    item: typeof p['item'] === 'string' ? t(`slate.checklist.item.${p['item']}`) : '',
    done: p['done'] === true ? t('activity.checklist.ticked') : t('activity.checklist.unticked'),
    kind: typeof p['kind'] === 'string' ? t(`activity.kinds.${p['kind']}`) : '',
    // P2-05: a storage quota in gigabytes (0: the platform default).
    gigabytes: typeof p['gigabytes'] === 'number' ? p['gigabytes'] : 0,
    // P2-05: how many addresses a notify draft took.
    count: typeof p['count'] === 'number' ? p['count'] : 0,
    // P2-03: a document's collection.
    collection:
      typeof p['collection'] === 'string' ? t(`documents.collections.${p['collection']}`) : '',
    // P3: a greenlight stage, vote, outcome, quadrant and check-list item number; a decision's tally.
    stage: typeof p['stage'] === 'string' ? t(`greenlight.stages.${p['stage']}`) : '',
    value: typeof p['value'] === 'string' ? t(`greenlight.votes.${p['value']}`) : '',
    outcome: typeof p['outcome'] === 'string' ? t(`greenlight.outcomes.${p['outcome']}`) : '',
    quadrant: typeof p['quadrant'] === 'string' ? t(`greenlight.quadrants.${p['quadrant']}`) : '',
    number: typeof p['item'] === 'number' ? p['item'] : 0,
    yes: typeof p['yes'] === 'number' ? p['yes'] : 0,
    no: typeof p['no'] === 'number' ? p['no'] : 0,
    // P4 run 2: an offer's deal type, and why Prodmee paused it (ids and codes only are stored).
    dealType:
      typeof p['deal_type'] === 'string' ? t(`content.dealTypes.${p['deal_type']}.label`) : '',
    offerReason:
      typeof p['reason'] === 'string' && e.event.startsWith('content.')
        ? t(`content.deals.frozenReasons.${p['reason']}`)
        : '',
  })
}
