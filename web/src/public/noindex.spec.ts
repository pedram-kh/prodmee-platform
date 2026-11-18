import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

/* P2-04 (DA-T8): nothing of the app is indexed; share pages above all. */
describe('noindex', () => {
  const root = resolve(__dirname, '../..')

  it('every page carries a robots noindex meta', () => {
    expect(readFileSync(resolve(root, 'index.html'), 'utf8')).toContain(
      '<meta name="robots" content="noindex, nofollow" />',
    )
  })

  it('robots.txt disallows everything', () => {
    expect(readFileSync(resolve(root, 'public/robots.txt'), 'utf8')).toMatch(
      /User-agent: \*\nDisallow: \/\n/,
    )
  })
})
