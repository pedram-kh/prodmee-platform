import { v1ProjectsShow, type NotificationResource } from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'

/**
 * Where a notification leads when it is opened (P2-02 review R2), or null if it leads nowhere.
 *
 * `added_to_project` opens the project (its id is in the data) when the person can still see it.
 * The check asks the project in the notification's own company (an explicit X-Company, so a refusal
 * never drops the active company); only then is that company made active. A project they can no
 * longer see, or a company they are no longer in, leads to the notifications page instead.
 */
export async function notificationTarget(n: NotificationResource): Promise<string | null> {
  if (n.type !== 'added_to_project') return null
  const projectId = n.data['project']
  const companyId = n.company?.id
  if (typeof projectId !== 'string' || typeof companyId !== 'string') return '/notifications'

  const response = await v1ProjectsShow(projectId, { headers: { 'X-Company': companyId } })
  if (response.status !== 200) return '/notifications'

  const company = useCompanyStore()
  if (company.activeId !== companyId) company.select(companyId)
  return `/projects/${projectId}`
}
