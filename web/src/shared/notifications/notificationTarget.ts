import {
  v1GreenlightShow,
  v1ProjectsShow,
  v1EventsShow,
  v1TasksShow,
  type NotificationResource,
} from '@/api/generated/prodmee'
import { useZone } from '@/doors/calendar/calendar'
import { local } from '@/doors/calendar/dates'
import { useCompanyStore } from '@/shared/company/companyStore'

/** Partnership notifications (P2-02 half 2); `data.company` is the recipient's own company (walk G4). */
export const COPRODUCTION_TYPES: readonly string[] = [
  'coproduction_invited',
  'coproduction_accepted',
  'coproduction_declined',
  'coproduction_removed',
  'coproduction_left',
  'coproduction_archived',
  'coproduction_restored',
]

/** P3: greenlight notifications about one project (`data.project`), in the notification's company. */
export const GREENLIGHT_PROJECT_TYPES: readonly string[] = [
  'greenlight_vote_needed',
  'greenlight_decided',
  'greenlight_needs_development',
  'greenlight_approver_named',
]

/** CH-010: task notifications (`data.task`), in the notification's company. */
export const TASK_TYPES: readonly string[] = [
  'task_assigned',
  'task_due_tomorrow',
  'task_commented',
  'task_assignee_lost_access',
]

/** P4 run 2: an offer's notices (`data.story`, `data.offer`). */
export const CONTENT_OFFER_TYPES: readonly string[] = [
  'content_offer_received',
  'content_offer_countered',
  'content_offer_revised',
  'content_offer_accepted',
  'content_offer_declined',
  'content_offer_withdrawn',
  'content_offer_frozen',
]

/** P4 run 2: an access request's notices (`data.story`). */
export const CONTENT_ACCESS_TYPES: readonly string[] = [
  'content_access_requested',
  'content_access_granted',
  'content_access_declined',
]

/**
 * P4 run 2: a deal or access notice. A writer's (no company) opens the Content door: the offer's
 * room, or the story's page for a request. A producer's (the company it is about) opens that
 * company's deal room, or the producer's story page for an answer to its request, once the company
 * is made active; a company the person is no longer in leads to the notifications page.
 */
function contentTarget(n: NotificationResource): string {
  const storyId = n.data['story']
  const offerId = n.data['offer']
  const offer = CONTENT_OFFER_TYPES.includes(n.type)
  const companyId = n.company?.id
  if (typeof companyId !== 'string') {
    if (offer) return typeof offerId === 'string' ? `/write/offers/${offerId}` : '/write/offers'
    return typeof storyId === 'string' ? `/write/stories/${storyId}` : '/write'
  }
  const company = useCompanyStore()
  if (!company.companies.some((c) => c.id === companyId)) return '/notifications'
  if (company.activeId !== companyId) company.select(companyId)
  if (offer)
    return typeof offerId === 'string' ? `/content/offers/${offerId}` : '/content?tab=offers'
  return typeof storyId === 'string' ? `/content/stories/${storyId}` : '/content'
}

/** Whether opening this notification leads somewhere. */
export function leadsSomewhere(n: NotificationResource): boolean {
  return (
    n.type === 'added_to_project' ||
    n.type === 'added_to_group' ||
    COPRODUCTION_TYPES.includes(n.type) ||
    GREENLIGHT_PROJECT_TYPES.includes(n.type) ||
    n.type === 'greenlight_committee_added' ||
    TASK_TYPES.includes(n.type) ||
    n.type === 'event_invited' ||
    n.type === 'content_story_unpublished' ||
    CONTENT_OFFER_TYPES.includes(n.type) ||
    CONTENT_ACCESS_TYPES.includes(n.type)
  )
}

/**
 * P3: a greenlight notification opens the pipeline in the notification's company: the project's
 * Greenlight tab for someone who may open the project, otherwise the pipeline-only page (an
 * approver or committee member not on the project, C1). The pipeline is asked with an explicit
 * X-Company first (as for added_to_project); a pipeline they can no longer see, or a company they
 * are no longer in, leads to the notifications page. Being put on the committee opens the
 * Greenlight page of that company.
 */
async function greenlightTarget(n: NotificationResource): Promise<string> {
  const companyId = n.company?.id
  const company = useCompanyStore()
  if (typeof companyId !== 'string') return '/notifications'
  if (n.type === 'greenlight_committee_added') {
    if (!company.companies.some((c) => c.id === companyId)) return '/notifications'
    if (company.activeId !== companyId) company.select(companyId)
    return '/greenlight'
  }
  const projectId = n.data['project']
  if (typeof projectId !== 'string') return '/notifications'
  const response = await v1GreenlightShow(projectId, { headers: { 'X-Company': companyId } })
  if (response.status !== 200) return '/notifications'
  if (company.activeId !== companyId) company.select(companyId)
  // CH-007 F6: the one pipeline page, for everyone who may view it (no project tab any more).
  return `/greenlight/${projectId}`
}

/**
 * Where a notification leads when it is opened (P2-02 review R2), or null if it leads nowhere.
 *
 * `added_to_project` opens the project (its id is in the data) when the person can still see it.
 * The check asks the project in the notification's own company (an explicit X-Company, so a refusal
 * never drops the active company); only then is that company made active. A project they can no
 * longer see, or a company they are no longer in, leads to the notifications page instead.
 *
 * A co-production notification (half 2 walk G4) opens in the recipient's own company, stored with
 * it: the project when they can see it there, otherwise that company's board (an invitation waits
 * on the board; a removed partner's board no longer has the project). A company they are no longer
 * in leads to the notifications page.
 */
export async function notificationTarget(n: NotificationResource): Promise<string | null> {
  // P4 (P10 = A): Prodmee unpublished one of your stories: its page in the Content door, which
  // shows the reason (no company: the writer's routes ignore X-Company).
  if (n.type === 'content_story_unpublished') {
    const storyId = n.data['story']
    return typeof storyId === 'string' ? `/write/stories/${storyId}` : '/write'
  }
  if (CONTENT_OFFER_TYPES.includes(n.type) || CONTENT_ACCESS_TYPES.includes(n.type))
    return contentTarget(n)
  // CH-008 (P3 = A): put in a group already on projects: that company's board, filtered by the group
  // (a company they are no longer in leads to the notifications page).
  if (n.type === 'added_to_group') {
    const companyId = n.company?.id
    const groupId = n.data['group']
    const company = useCompanyStore()
    if (typeof companyId !== 'string' || !company.companies.some((c) => c.id === companyId))
      return '/notifications'
    if (company.activeId !== companyId) company.select(companyId)
    return typeof groupId === 'string' ? `/slate?group=${groupId}` : '/slate'
  }
  // CH-010: a task notice opens the task on the Tasks page, in the notification's company, when the
  // person still sees it (asked with an explicit X-Company first); otherwise the notifications page.
  if (TASK_TYPES.includes(n.type)) {
    const companyId = n.company?.id
    const taskId = n.data['task']
    if (typeof companyId !== 'string' || typeof taskId !== 'string') return '/notifications'
    const response = await v1TasksShow(taskId, { headers: { 'X-Company': companyId } })
    if (response.status !== 200) return '/notifications'
    const company = useCompanyStore()
    if (company.activeId !== companyId) company.select(companyId)
    return `/tasks?task=${taskId}`
  }
  // CH-010 part B: an invitation opens the event on the calendar, at its day, in the notification's
  // company, when the person still sees it (asked there first); otherwise the notifications page.
  if (n.type === 'event_invited') {
    const companyId = n.company?.id
    const eventId = n.data['event']
    if (typeof companyId !== 'string' || typeof eventId !== 'string') return '/notifications'
    const response = await v1EventsShow(eventId, { headers: { 'X-Company': companyId } })
    if (response.status !== 200) return '/notifications'
    const company = useCompanyStore()
    if (company.activeId !== companyId) company.select(companyId)
    const e = response.data.data
    const day = e.allDay ? e.startsOn : e.startsAt ? local(e.startsAt, useZone().value).day : null
    return `/calendar?event=${eventId}${day ? `&day=${day}` : ''}`
  }
  if (GREENLIGHT_PROJECT_TYPES.includes(n.type) || n.type === 'greenlight_committee_added')
    return greenlightTarget(n)
  const coproduction = COPRODUCTION_TYPES.includes(n.type)
  if (n.type !== 'added_to_project' && !coproduction) return null
  const projectId = n.data['project']
  const companyId = coproduction ? n.data['company'] : n.company?.id
  if (typeof projectId !== 'string' || typeof companyId !== 'string') return '/notifications'

  const company = useCompanyStore()
  const response = await v1ProjectsShow(projectId, { headers: { 'X-Company': companyId } })
  if (response.status === 200) {
    if (company.activeId !== companyId) company.select(companyId)
    return `/projects/${projectId}`
  }
  if (!coproduction || !company.companies.some((c) => c.id === companyId)) return '/notifications'
  if (company.activeId !== companyId) company.select(companyId)
  return '/slate'
}
