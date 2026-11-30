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

/*
 * CH-007 F5: the console shows both names: the account's, and the display name the person is
 * shown by everywhere else, when it is set and differs ("Ana García (shown as Ana G.)").
 */
export function bothNames(
  account: string,
  shown: string | null | undefined,
  t: (key: string, values: Record<string, string>) => string,
): string {
  return shown && shown !== account ? t('admin.shownAs', { account, shown }) : account
}

export function count(n: number, locale: string): string {
  return new Intl.NumberFormat(locale).format(n)
}

export const MODEL_LABELS: Record<string, string> = {
  'claude-sonnet-5-5': 'Claude Sonnet 5.5',
  'claude-opus-5-5': 'Claude Opus 5.5',
  'claude-haiku-5-5': 'Claude Haiku 5.5',
}
