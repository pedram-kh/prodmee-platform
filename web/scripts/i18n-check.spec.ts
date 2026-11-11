// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { join } from 'node:path'

import { checkLocaleDir } from './i18n-check.ts'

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
})
