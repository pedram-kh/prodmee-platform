import type { Score } from './types'
import { SCORES } from './types'

type Translate = (key: string, named: Record<string, unknown>, plural: number) => string

/**
 * P3 walk D3: a quadrant's count line, "2 Strong, 1 OK" (only the scores someone gave, among the
 * people who still count); empty when nobody has scored it.
 */
export function tallyLine(t: Translate, tally: Record<Score, number>): string {
  return SCORES.filter((s) => (tally[s] ?? 0) > 0)
    .map((s) => t(`greenlight.quadrant.tally.${s}`, { n: tally[s] }, tally[s]))
    .join(', ')
}

// Intl.ListFormat (every supported browser has it; the project's TypeScript lib predates it).
type ListFormat = new (
  locale: string,
  options: { style: 'long'; type: 'conjunction' },
) => { format: (list: string[]) => string }

/** "Ann", "Ann and Ben", "Ann, Ben and Cid" (Spanish "Ann, Ben y Cid"), in the locale's own way. */
export function joinNames(names: string[], locale: string): string {
  const List = (Intl as unknown as { ListFormat: ListFormat }).ListFormat
  return new List(locale, { style: 'long', type: 'conjunction' }).format(names)
}
