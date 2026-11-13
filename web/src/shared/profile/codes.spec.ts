import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

import { COUNTRIES, LANGUAGES } from './codes'
import { codeOptions, displayName } from './displayNames'

// The web lists must be the API's (api/config/prodmee/locales.php), or a choice offered here
// would be refused there.
function apiList(name: 'countries' | 'languages'): string[] {
  // Vitest runs from web/ (jsdom gives import.meta.url no file: scheme).
  const php = readFileSync(resolve(process.cwd(), '../api/config/prodmee/locales.php'), 'utf8')
  const block = php.split(`'${name}' => [`)[1]?.split('],')[0] ?? ''
  return [...block.matchAll(/'([A-Za-z]{2})'/g)].map((m) => m[1] as string)
}

describe('profile codes', () => {
  it('match the API lists exactly', () => {
    expect([...COUNTRIES]).toEqual(apiList('countries'))
    expect([...LANGUAGES]).toEqual(apiList('languages'))
    expect(COUNTRIES).toHaveLength(249)
  })

  it('are named in the active language and sorted by that name', () => {
    expect(displayName('region', 'ES', 'en')).toBe('Spain')
    expect(displayName('region', 'ES', 'es')).toBe('España')
    expect(displayName('language', 'de', 'es')).toBe('alemán')
    const names = codeOptions('region', 'en').map((o) => o.label)
    expect(names).toEqual([...names].sort(new Intl.Collator('en').compare))
  })
})
