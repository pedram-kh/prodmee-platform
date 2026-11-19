/*
 * Money on the web (P2-05, DB-3): the API stores and sums integers in minor units; the person types
 * and reads decimals. `exponent` is the currency's minor-unit digits (CLP 0, the others 2), given by
 * the API with each plan. Never floats for arithmetic: a typed amount is split at its decimal mark.
 */

/** A typed amount ("1 500,50", "1,500.50", "1500") in minor units, or null when it is not one. */
export function toMinor(text: string, exponent: number): number | null {
  const raw = text.replace(/[\s ']/g, '')
  if (raw === '') return 0
  if (!/^\d[\d.,]*$/.test(raw)) return null
  // The decimal mark is the last . or , followed by at most `exponent` digits; others group thousands.
  const last = Math.max(raw.lastIndexOf('.'), raw.lastIndexOf(','))
  let whole = raw
  let fraction = ''
  if (last >= 0 && raw.length - last - 1 <= exponent && raw.length - last - 1 > 0) {
    whole = raw.slice(0, last)
    fraction = raw.slice(last + 1)
  }
  whole = whole.replace(/[.,]/g, '')
  if (!/^\d+$/.test(whole) || !/^\d*$/.test(fraction)) return null
  const minor = Number(whole + fraction.padEnd(exponent, '0'))
  return Number.isSafeInteger(minor) ? minor : null
}

/** Minor units as the person reads them: "€1,500.50", "CLP 150.000". */
export function formatMinor(
  minor: number,
  currency: string,
  exponent: number,
  locale: string,
): string {
  const value = minor / 10 ** exponent
  try {
    return new Intl.NumberFormat(locale, {
      style: 'currency',
      currency,
      minimumFractionDigits: exponent,
      maximumFractionDigits: exponent,
    }).format(value)
  } catch {
    return `${currency} ${value.toFixed(exponent)}`
  }
}

/** Minor units as an editable plain number ("1500.50"), for an input's starting value. */
export function minorToInput(minor: number, exponent: number): string {
  if (exponent === 0) return String(minor)
  const s = String(minor).padStart(exponent + 1, '0')
  return `${s.slice(0, -exponent)}.${s.slice(-exponent)}`
}

/** Spent against budget, rounded down, as the prototype (0 when there is no budget and nothing spent). */
export function percent(spent: number, budget: number): number {
  if (budget <= 0) return spent > 0 ? 100 : 0
  return Math.floor((spent * 100) / budget)
}
