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
] as const

/** The sentence for an activity row, in the current language; names were resolved by the API. */
export function activityText(e: ActivityEntryResource, t: T): string {
  const p = e.properties as Record<string, unknown>
  const role = (code: unknown) => (typeof code === 'string' ? t(`roles.${code}`) : '')
  const fields = Array.isArray(p['fields'])
    ? (p['fields'] as string[]).map((f) => t(`activity.fields.${f}`)).join(', ')
    : ''
  return t(`activity.events.${e.event}`, {
    actor: e.actor?.name ?? t('activity.system'),
    subject: e.subject?.label ?? t('activity.someone'),
    role: role(p['role']),
    from: role(p['from']),
    to: role(p['to']),
    fields,
    change: typeof p['change'] === 'string' ? t(`activity.logo.${p['change']}`) : '',
    flag: typeof p['flag'] === 'string' ? p['flag'] : '',
    state: p['to'] === true ? t('activity.on') : t('activity.off'),
    tool: typeof p['tool'] === 'string' ? t(`activity.tools.${p['tool']}`) : '',
    reason: typeof p['reason'] === 'string' ? t(`activity.reasons.${p['reason']}`) : '',
  })
}
