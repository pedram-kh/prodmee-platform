import { computed } from 'vue'

import type { EventResource } from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { browserTimeZone } from '@/shared/profile/timeZone'
import { local, type Day } from './dates'

/** P10 = A: the six event types, each with its colour token (`--event-<type>`). */
export const TYPES = ['meeting', 'shoot', 'deadline', 'delivery', 'callback', 'other'] as const
export type EventType = (typeof TYPES)[number]

export const VIEWS = ['month', 'week', 'day'] as const
export type CalendarView = (typeof VIEWS)[number]

/** The zone the calendar is shown in (P3): the person's, else the browser's, else UTC. */
export function useZone() {
  const auth = useAuthStore()
  return computed(() => auth.user?.timeZone ?? browserTimeZone() ?? 'UTC')
}

/** The days an event covers in `zone` (both ends included). */
export function eventDays(e: EventResource, zone: string): { first: Day; last: Day } {
  if (e.allDay) return { first: e.startsOn!, last: e.endsOn ?? e.startsOn! }
  const first = local(e.startsAt!, zone).day
  // An event ending at midnight ends on the day before.
  const end = local(Date.parse(e.endsAt!) - 1, zone).day
  return { first, last: end < first ? first : end }
}

export function covers(e: EventResource, day: Day, zone: string): boolean {
  const { first, last } = eventDays(e, zone)
  return first <= day && day <= last
}

/** Sort: all-day first, then by start. */
export function byStart(a: EventResource, b: EventResource): number {
  if (a.allDay !== b.allDay) return a.allDay ? -1 : 1
  const sa = a.allDay ? a.startsOn! : a.startsAt!
  const sb = b.allDay ? b.startsOn! : b.startsAt!
  return sa < sb ? -1 : sa > sb ? 1 : a.title.localeCompare(b.title)
}

/** "10:00–11:30" in `zone`, or "" for all-day. */
export function timeRange(e: EventResource, zone: string, locale: string): string {
  if (e.allDay) return ''
  const f = new Intl.DateTimeFormat(locale, { timeZone: zone, hour: '2-digit', minute: '2-digit' })
  return `${f.format(new Date(e.startsAt!))}–${f.format(new Date(e.endsAt!))}`
}
