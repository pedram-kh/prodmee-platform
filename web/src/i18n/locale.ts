import { watch, type Ref } from 'vue'

import { setRequestLocale } from '@/api/session'
import { SUPPORTED_LOCALES, type AppLocale } from '@/i18n'

export function isAppLocale(value: string): value is AppLocale {
  return (SUPPORTED_LOCALES as readonly string[]).includes(value)
}

/** Keeps <html lang> and the API's Accept-Language in step with the UI language. */
export function syncLocale(locale: Ref<string>): void {
  watch(
    locale,
    (value) => {
      document.documentElement.lang = value
      setRequestLocale(value)
    },
    { immediate: true },
  )
}
