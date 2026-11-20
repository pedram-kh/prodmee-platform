/**
 * Sícala's costs in US dollars from millionths (P1-06; shared in P2-06 by the usage page, the
 * transcription dialog and the cost note). A call costs fractions of a cent: amounts under a cent
 * show four decimals, not "$0.00".
 */
export function usd(micros: number, locale: string): string {
  const digits = micros > 0 && micros < 10_000 ? 4 : 2
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  }).format(micros / 1_000_000)
}
