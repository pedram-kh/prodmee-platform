import { createI18n } from 'vue-i18n'

import en from './en.json'
import es from './es.json'

export const SUPPORTED_LOCALES = ['en', 'es'] as const
export type AppLocale = (typeof SUPPORTED_LOCALES)[number]

// English is the source of truth for the message schema; `npm run i18n:check` enforces parity.
export type MessageSchema = typeof en

export function createAppI18n(locale: AppLocale = 'en') {
  return createI18n<[MessageSchema], AppLocale>({
    legacy: false,
    locale,
    fallbackLocale: 'en',
    messages: { en, es },
  })
}
