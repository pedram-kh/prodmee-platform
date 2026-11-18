/** A date as `YYYY-MM-DD` in the person's own time zone (the date input's value). */
export function localDate(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * The last second of a chosen day in the person's time zone, as ISO (P2-04, PQ1 = A): a link set
 * to expire on the 30th works through the 30th where the person is.
 */
export function endOfLocalDay(day: string): string {
  const [y, m, d] = day.split('-').map(Number)
  return new Date(y ?? 1970, (m ?? 1) - 1, d ?? 1, 23, 59, 59).toISOString()
}
