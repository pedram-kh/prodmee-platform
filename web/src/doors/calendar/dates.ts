/*
 * Calendar dates (CH-010 T5, P3): days are calendar days ("YYYY-MM-DD") in the person's time zone;
 * timed events are UTC instants shown in that zone. Plain Intl, no date library: a zone's offset at
 * an instant is read from Intl, and a local wall time is turned into an instant by two passes (exact
 * across DST changes except inside the skipped hour, which moves forward, as calendars do).
 */

export type Day = string

const pad = (n: number) => String(n).padStart(2, '0')

/** A day from its parts (month 1–12). */
export function dayOf(y: number, m: number, d: number): Day {
  const t = new Date(Date.UTC(y, m - 1, d))
  return `${t.getUTCFullYear()}-${pad(t.getUTCMonth() + 1)}-${pad(t.getUTCDate())}`
}

export function parts(day: Day): { y: number; m: number; d: number } {
  const [y, m, d] = day.split('-').map(Number)
  return { y: y!, m: m!, d: d! }
}

export function addDays(day: Day, n: number): Day {
  const { y, m, d } = parts(day)
  return dayOf(y, m, d + n)
}

export function addMonths(day: Day, n: number): Day {
  const { y, m } = parts(day)
  return dayOf(y, m + n, 1)
}

/** 0 = Monday … 6 = Sunday (weeks start on Monday). */
export function weekday(day: Day): number {
  const { y, m, d } = parts(day)
  return (new Date(Date.UTC(y, m - 1, d)).getUTCDay() + 6) % 7
}

export function startOfWeek(day: Day): Day {
  return addDays(day, -weekday(day))
}

export function daysBetween(a: Day, b: Day): number {
  const pa = parts(a)
  const pb = parts(b)
  return Math.round((Date.UTC(pb.y, pb.m - 1, pb.d) - Date.UTC(pa.y, pa.m - 1, pa.d)) / 86_400_000)
}

/** The 6 × 7 days of a month view (Monday first), and the month's first day. */
export function monthGrid(day: Day): Day[] {
  const { y, m } = parts(day)
  const first = startOfWeek(dayOf(y, m, 1))
  return Array.from({ length: 42 }, (_, i) => addDays(first, i))
}

const formatters = new Map<string, Intl.DateTimeFormat>()
function wall(zone: string): Intl.DateTimeFormat {
  let f = formatters.get(zone)
  if (!f) {
    f = new Intl.DateTimeFormat('en-US', {
      timeZone: zone,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    })
    formatters.set(zone, f)
  }
  return f
}

/** The wall clock in `zone` at an instant. */
export function local(iso: string | number, zone: string): { day: Day; minutes: number } {
  const bits: Record<string, number> = {}
  for (const p of wall(zone).formatToParts(new Date(iso))) {
    if (p.type !== 'literal') bits[p.type] = Number(p.value)
  }
  return {
    day: `${bits.year}-${pad(bits.month!)}-${pad(bits.day!)}`,
    minutes: (bits.hour! % 24) * 60 + bits.minute!,
  }
}

/** The zone's offset from UTC, in minutes, at an instant. */
function offset(ms: number, zone: string): number {
  const l = local(ms, zone)
  const { y, m, d } = parts(l.day)
  const asUtc = Date.UTC(y, m - 1, d) + l.minutes * 60_000
  return Math.round((asUtc - Math.floor(ms / 60_000) * 60_000) / 60_000)
}

/** The instant (ISO, UTC) of a wall time `minutes` after midnight of `day` in `zone`. */
export function instant(day: Day, minutes: number, zone: string): string {
  const { y, m, d } = parts(day)
  const guess = Date.UTC(y, m - 1, d) + minutes * 60_000
  let ms = guess - offset(guess, zone) * 60_000
  ms = guess - offset(ms, zone) * 60_000
  return new Date(ms).toISOString().replace('.000Z', 'Z')
}

/** "HH:MM" for minutes after midnight. */
export function hhmm(minutes: number): string {
  return `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`
}

export function minutesOf(text: string): number {
  const [h, m] = text.split(':').map(Number)
  return (h ?? 0) * 60 + (m ?? 0)
}

/**
 * Where a new event from the month starts (CH-011 X4, Pedram 2026-12-06): today, the next full hour
 * (at the latest 23:00, so it stays today); any other day, 10:00. In minutes after midnight.
 */
export function newEventStart(day: Day, zone: string, now = Date.now()): number {
  const here = local(now, zone)
  if (day !== here.day) return 600
  return Math.min((Math.floor(here.minutes / 60) + 1) * 60, 23 * 60)
}

/** Today in `zone`. */
export function today(zone: string, now = Date.now()): Day {
  return local(now, zone).day
}
