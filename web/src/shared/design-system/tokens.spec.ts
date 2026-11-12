// The design tokens (P1-03, D3, D7): colour pairs used for text meet WCAG AA, every var(--…) used
// in the app is defined, and every @media uses the one phone breakpoint.
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = join(__dirname, '..', '..', '..')
const tokensCss = readFileSync(join(__dirname, 'tokens.css'), 'utf8')

function tokens(): Map<string, string> {
  const map = new Map<string, string>()
  for (const m of tokensCss.matchAll(/(--[\w-]+)\s*:\s*([^;]+);/g)) {
    map.set(m[1] as string, (m[2] as string).trim())
  }
  return map
}

function luminance(hex: string): number {
  const h = hex.replace('#', '')
  const full = h.length === 3 ? [...h].map((c) => c + c).join('') : h
  const channels = [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16) / 255)
  const [r, g, b] = channels.map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
  return 0.2126 * (r as number) + 0.7152 * (g as number) + 0.0722 * (b as number)
}

function contrast(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return ((hi as number) + 0.05) / ((lo as number) + 0.05)
}

function sources(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) {
      if (name !== 'generated') sources(path, out)
    } else if (/\.(vue|css)$/.test(name)) {
      out.push(path)
    }
  }
  return out
}

const BACKGROUNDS = ['--bg', '--surface', '--card', '--card2']
// Every token used as text colour, and the AA ratio it needs (4.5:1 normal text).
const TEXT = [
  '--text',
  '--text2',
  '--text3',
  '--red-text',
  '--ok',
  '--info-text',
  '--warn',
  '--danger-text',
]

describe('design tokens', () => {
  it('every colour pair used for text meets WCAG AA', () => {
    const t = tokens()
    const failures: string[] = []
    for (const fg of TEXT) {
      for (const bg of BACKGROUNDS) {
        const ratio = contrast(t.get(fg) as string, t.get(bg) as string)
        if (ratio < 4.5) failures.push(`${fg} on ${bg}: ${ratio.toFixed(2)}`)
      }
    }
    // Text on the red button, and on its hover colour.
    for (const bg of ['--red', '--red2']) {
      const ratio = contrast(t.get('--on-red') as string, t.get(bg) as string)
      if (ratio < 4.5) failures.push(`--on-red on ${bg}: ${ratio.toFixed(2)}`)
    }
    expect(failures).toEqual([])
  })

  it('the prototype values are kept except the two lifted for contrast (P5)', () => {
    const t = tokens()
    expect([
      t.get('--bg'),
      t.get('--surface'),
      t.get('--card'),
      t.get('--card2'),
      t.get('--red'),
    ]).toEqual(['#0b0d12', '#11151d', '#181e2a', '#232a39', '#d23b35'])
    expect(t.get('--text3')).toBe('#8a919e')
    expect(t.get('--red-text')).toBe('#de706c')
  })

  it('every var(--…) used in the app is defined in tokens.css', () => {
    const defined = new Set(tokens().keys())
    const missing = new Set<string>()
    for (const file of sources(join(root, 'src'))) {
      const text = readFileSync(file, 'utf8')
      for (const m of text.matchAll(/var\((--[\w-]+)/g)) {
        const name = m[1] as string
        // Custom properties set at runtime by components (`--pm-…`) are local, not tokens.
        if (!defined.has(name) && !name.startsWith('--pm-'))
          missing.add(`${name} (${file.replace(root, '')})`)
      }
    }
    expect([...missing]).toEqual([])
  })

  it('every @media uses the one phone breakpoint or a user preference', () => {
    const offences: string[] = []
    for (const file of sources(join(root, 'src'))) {
      const text = readFileSync(file, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
      for (const m of text.matchAll(/@media\s*([^{]+)\{/g)) {
        const query = (m[1] as string).trim()
        if (query !== '(max-width: 760px)' && !query.startsWith('(prefers-')) {
          offences.push(`${file.replace(root, '')}: ${query}`)
        }
      }
    }
    expect(offences).toEqual([])
    expect(tokens().get('--bp-phone')).toBe('760px')
  })
})
