import { COUNTRIES, LANGUAGES } from './codes'

/** A code's name in the given language (Intl.DisplayNames), or the code itself if unknown. */
export function displayName(type: 'region' | 'language', code: string, locale: string): string {
  try {
    return new Intl.DisplayNames([locale], { type }).of(code) ?? code
  } catch {
    return code
  }
}

export interface CodeOption {
  value: string
  label: string
}

/** The codes as select options, sorted by their name in this language. */
export function codeOptions(type: 'region' | 'language', locale: string): CodeOption[] {
  const codes: readonly string[] = type === 'region' ? COUNTRIES : LANGUAGES
  const collator = new Intl.Collator(locale)
  return codes
    .map((code) => ({ value: code, label: displayName(type, code, locale) }))
    .sort((a, b) => collator.compare(a.label, b.label))
}
