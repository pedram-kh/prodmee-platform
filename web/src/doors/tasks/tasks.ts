import type { TaskResource } from '@/api/generated/prodmee'

/** CH-010 T2: the four fixed statuses, in board order, and the three priorities. */
export const STATUSES = ['todo', 'in_progress', 'review', 'done'] as const
export type TaskStatus = (typeof STATUSES)[number]
export const PRIORITIES = ['high', 'medium', 'low'] as const

type T = (key: string, values?: Record<string, unknown>) => string

/** Days from today (the person's own day, computed in the browser's zone) to a date-only `dueOn`. */
export function daysUntil(dueOn: string, today = new Date()): number {
  const [y, m, d] = dueOn.split('-').map(Number)
  const due = Date.UTC(y!, m! - 1, d!)
  const now = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())
  return Math.round((due - now) / 86_400_000)
}

/**
 * The due label (prototype L1853–L1858): "3d overdue", "Due today", "Due tomorrow", "In 4d", or the
 * date. Overdue itself comes from the API (one definition, in the person's time zone, P3).
 */
export function dueLabel(task: Pick<TaskResource, 'dueOn' | 'overdue' | 'status'>, t: T): string {
  if (!task.dueOn) return ''
  const days = daysUntil(task.dueOn)
  if (task.status !== 'done' && task.overdue)
    return t('tasks.due.overdue', { n: Math.max(1, -days) })
  if (days === 0) return t('tasks.due.today')
  if (days === 1) return t('tasks.due.tomorrow')
  if (days > 1 && days <= 14) return t('tasks.due.inDays', { n: days })
  return t('tasks.due.on', { date: shortDay(task.dueOn) })
}

/** A date-only value as a short local date (no time zone shift: it is a calendar day). */
export function shortDay(day: string, locale?: string): string {
  const [y, m, d] = day.split('-').map(Number)
  return new Intl.DateTimeFormat(locale, {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(y!, m! - 1, d!)))
}

/** Today as YYYY-MM-DD in the browser's zone (a date input's value). */
export function todayIso(now = new Date()): string {
  const p = (n: number) => String(n).padStart(2, '0')
  return `${now.getFullYear()}-${p(now.getMonth() + 1)}-${p(now.getDate())}`
}
