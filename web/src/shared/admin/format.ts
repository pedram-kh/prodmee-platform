// Formatting for the admin console (P1-07): money in USD micros (four decimals under a cent, as
// Settings → Sícala, P1-06) and counts.
export function money(micros: number, locale: string): string {
  const digits = micros > 0 && micros < 10_000 ? 4 : 2
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  }).format(micros / 1_000_000)
}

export function count(n: number, locale: string): string {
  return new Intl.NumberFormat(locale).format(n)
}

export const MODEL_LABELS: Record<string, string> = {
  'claude-sonnet-5-5': 'Claude Sonnet 5.5',
  'claude-opus-5-5': 'Claude Opus 5.5',
  'claude-haiku-5-5': 'Claude Haiku 5.5',
}
