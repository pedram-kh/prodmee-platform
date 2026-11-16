import { v1ProjectsShow, type NotificationResource } from '@/api/generated/prodmee'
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

/** Whether opening this notification leads somewhere. */
export function leadsSomewhere(n: NotificationResource): boolean {
  return n.type === 'added_to_project' || COPRODUCTION_TYPES.includes(n.type)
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
