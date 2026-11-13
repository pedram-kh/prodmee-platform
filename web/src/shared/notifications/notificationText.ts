import type { NotificationResource } from '@/api/generated/prodmee'

type T = (key: string, values?: Record<string, unknown>) => string

/** The sentence for a notification, in the current language (P1-05, D5). */
export function notificationText(n: NotificationResource, t: T): string {
  const role = typeof n.data['role'] === 'string' ? t(`roles.${n.data['role']}`) : ''
  return t(`notifications.types.${n.type}`, {
    actor: n.actor?.name ?? t('notifications.someone'),
    company: n.company?.name ?? '',
    role,
  })
}
