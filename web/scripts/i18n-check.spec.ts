// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { join } from 'node:path'

import { checkLocaleDir, checkUsedKeys, keysInSource } from './i18n-check.ts'

const fixture = (name: string) => join(import.meta.dirname, '__fixtures__', 'i18n', name)

describe('i18n-check', () => {
  it('fails when a key is missing in one locale', () => {
    expect(checkLocaleDir(fixture('missing'))).toEqual(['es: missing key "a.c"'])
  })

  it('fails when a value is empty', () => {
    expect(checkLocaleDir(fixture('empty'))).toEqual(['es: empty value for "a.c"'])
  })

  it('passes when locales match', () => {
    expect(checkLocaleDir(fixture('match'))).toEqual([])
  })

  it('passes for the real locale files', () => {
    expect(checkLocaleDir(join(import.meta.dirname, '..', 'src', 'i18n'))).toEqual([])
  })

  // P2-04 walk F7 (Q-T): a key the code names but the locales lack fails the check.
  it('fails when the code names a key the locales do not have (the old ui.save case)', () => {
    const used = join(import.meta.dirname, '__fixtures__', 'i18n-used')
    expect(checkUsedKeys(join(used, 'locales'), join(used, 'src'))).toEqual([
      'en: no key starts with "buyers." (used in nested/OldDialog.vue)',
      'es: no key starts with "buyers." (used in nested/OldDialog.vue)',
      'en: missing key "ui.save" (used in nested/OldDialog.vue)',
      'es: missing key "ui.save" (used in nested/OldDialog.vue)',
    ])
  })

  it('reads literal, template and concatenated keys; not x.t() calls', () => {
    expect(
      keysInSource(
        "t('a.b'); $t(\"c.d\"); t(`e.${x}`); t('f.' + y); i18n.global.t('g.h'); o.t('no'); format('no')",
      ),
    ).toEqual([
      { key: 'a.b', prefix: false },
      { key: 'c.d', prefix: false },
      { key: 'e.', prefix: true },
      { key: 'f.', prefix: true },
      { key: 'g.h', prefix: false },
    ])
  })

  it('passes for the real code and locale files', () => {
    const web = join(import.meta.dirname, '..')
    expect(checkUsedKeys(join(web, 'src', 'i18n'), join(web, 'src'))).toEqual([])
  })
})
