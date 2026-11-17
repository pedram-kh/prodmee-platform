/*
 * The words for why a document was not read, or was read in part (P2-03; re-walk fixes X2, X4, X5).
 * Shared by the Sícala panel and auto-fill so both say the same thing.
 */
type Translate = (key: string, values?: Record<string, unknown>) => string

export interface DocumentNotRead {
  reason: string
  pages?: string | number
  limit?: string | number
}

export function documentReason(t: Translate, locale: string, d: DocumentNotRead): string {
  if (d.reason === 'too_many_pages' && d.pages !== undefined && d.limit !== undefined) {
    return t('sicala.documents.reasons.too_many_pages_count', {
      pages: number(locale, d.pages),
      limit: number(locale, d.limit),
    })
  }
  return t(`sicala.documents.reasons.${d.reason}`)
}

export function documentCut(
  t: Translate,
  locale: string,
  d: { name: string; sent: string | number; total: string | number },
): string {
  return t('sicala.documents.cutItem', {
    name: d.name,
    sent: number(locale, d.sent),
    total: number(locale, d.total),
  })
}

function number(locale: string, value: string | number): string {
  const n = Number(value)
  return Number.isFinite(n) ? n.toLocaleString(locale) : String(value)
}
