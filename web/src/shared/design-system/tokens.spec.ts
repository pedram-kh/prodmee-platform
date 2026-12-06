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

// CH-001: the design system's dark surfaces (docs/DESIGN-SYSTEM.md, Token map).
const BACKGROUNDS = ['--bg', '--surface', '--card', '--card2', '--bg-topbar']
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
  '--suggested-text',
  '--success-text',
  '--status-neutral',
  // CH-001 part 3: the stage pills' words.
  '--stage-idea-text',
  '--stage-development-text',
  '--stage-packaging-text',
  '--stage-financing-text',
  '--stage-preproduction-text',
  '--stage-production-text',
  '--stage-postproduction-text',
  '--stage-delivered-text',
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
    // White on the accent (the primary button), and on its hover colour.
    for (const bg of ['--red', '--red2']) {
      const ratio = contrast(t.get('--on-red') as string, t.get(bg) as string)
      if (ratio < 4.5) failures.push(`--on-red on ${bg}: ${ratio.toFixed(2)}`)
    }
    // The accent as text on the active nav item's fill (accent-subtle).
    for (const fg of ['--red-text', '--text']) {
      const ratio = contrast(t.get(fg) as string, t.get('--red-glow2') as string)
      if (ratio < 4.5) failures.push(`${fg} on --red-glow2: ${ratio.toFixed(2)}`)
    }
    // P3 walk F2: the Success button's label on its fill.
    {
      const ratio = contrast(t.get('--success-text') as string, t.get('--success-subtle') as string)
      if (ratio < 4.5) failures.push(`--success-text on --success-subtle: ${ratio.toFixed(2)}`)
    }
    expect(failures).toEqual([])
  })

  it("the design system's dark values (CH-001; CH-007 F1 the prototype's blue surfaces): surfaces, white on the accent, the accent as text", () => {
    const t = tokens()
    expect([
      t.get('--bg'),
      t.get('--surface'),
      t.get('--card'),
      t.get('--card2'),
      t.get('--bg-topbar'),
      t.get('--border'),
      t.get('--border2'),
    ]).toEqual(['#0b0d12', '#11151d', '#181e2a', '#232a39', '#141922', '#2b3344', '#384154'])
    expect([t.get('--red'), t.get('--on-red'), t.get('--red-text'), t.get('--red-glow2')]).toEqual([
      '#d23b35',
      '#fff',
      '#e5736e',
      '#3a1917',
    ])
    expect([t.get('--text'), t.get('--text2'), t.get('--text3')]).toEqual([
      '#ededed',
      '#a0a0a8',
      '#9399a6',
    ])
  })

  it('no font size below 10.5px; every spacing step is on the 4px scale (CH-001)', () => {
    const t = tokens()
    const small = [...t].filter(([k, v]) => k.startsWith('--fs-') && parseFloat(v) < 10.5)
    expect(small).toEqual([])
    const scale = [
      '0',
      '4px',
      '8px',
      '12px',
      '16px',
      '20px',
      '24px',
      '32px',
      '40px',
      '48px',
      '64px',
    ]
    const off = [...t].filter(([k, v]) => /^--sp-\d+$/.test(k) && !scale.includes(v))
    expect(off).toEqual([])
  })

  it("every status tone's word meets AA on its own 15 % tint, over each surface (CH-001 part 4)", () => {
    const t = tokens()
    const hex = (h: string) => {
      const x = h.replace('#', '')
      const full = x.length === 3 ? [...x].map((c) => c + c).join('') : x
      return [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16))
    }
    const toHex = (c: number[]) =>
      '#' + c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')
    // A tint is "rgb(r g b / a%)" or a hex colour; laid over the surface it sits on.
    const over = (tint: string, under: string) => {
      const m = tint.match(/rgb\((\d+) (\d+) (\d+) \/ (\d+)%\)/)
      if (!m) return tint
      const a = Number(m[4]) / 100
      const u = hex(under)
      return toHex([1, 2, 3].map((i, k) => a * Number(m[i]) + (1 - a) * (u[k] as number)))
    }
    const TONES: [string, string][] = [
      ['--ok', '--ok-glow'],
      ['--info-text', '--info-glow'],
      ['--warn', '--warn-glow'],
      ['--danger-text', '--danger-glow'],
      ['--status-neutral', '--status-neutral-glow'],
      ['--suggested-text', '--ai-glow'],
    ]
    const failures: string[] = []
    for (const [fg, tint] of TONES) {
      for (const bg of BACKGROUNDS) {
        const ratio = contrast(
          t.get(fg) as string,
          over(t.get(tint) as string, t.get(bg) as string),
        )
        if (ratio < 4.5) failures.push(`${fg} on ${tint} over ${bg}: ${ratio.toFixed(2)}`)
      }
    }
    expect(failures).toEqual([])
  })

  it('CH-011 X5: the six event types have six distinct tones, each mark 3:1 on every surface, the chip words AA on each tint', () => {
    const t = tokens()
    const resolve = (name: string): string => {
      const v = t.get(name) as string
      const ref = v.match(/^var\((--[\w-]+)\)$/)
      return ref ? resolve(ref[1] as string) : v
    }
    const blend = (tint: string, under: string) => {
      const m = tint.match(/rgb\((\d+) (\d+) (\d+) \/ (\d+)%\)/)
      if (!m) return tint
      const a = Number(m[4]) / 100
      const u = under.replace('#', '')
      return (
        '#' +
        [1, 2, 3]
          .map((i, k) =>
            Math.round(a * Number(m[i]) + (1 - a) * parseInt(u.slice(k * 2, k * 2 + 2), 16))
              .toString(16)
              .padStart(2, '0'),
          )
          .join('')
      )
    }
    const TYPES = ['meeting', 'shoot', 'deadline', 'delivery', 'callback', 'other']
    const tones = TYPES.map((x) => resolve(`--event-${x}`).toLowerCase())
    expect(new Set(tones).size).toBe(TYPES.length)
    // Distinct to the eye, not only by value: two reds (--red, --danger) are the same colour. Every
    // two coloured tones are at least 30° of hue apart (the grey "other" has no hue).
    const hsl = (hex: string): { h: number; s: number } => {
      const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(1 + i, 3 + i), 16) / 255) as [
        number,
        number,
        number,
      ]
      const max = Math.max(r, g, b)
      const min = Math.min(r, g, b)
      const d = max - min
      const l = (max + min) / 2
      const sat = d === 0 ? 0 : d / (1 - Math.abs(2 * l - 1))
      let h = 0
      if (d !== 0) {
        if (max === r) h = ((g - b) / d) % 6
        else if (max === g) h = (b - r) / d + 2
        else h = (r - g) / d + 4
      }
      return { h: (h * 60 + 360) % 360, s: sat }
    }
    const coloured = TYPES.map((x, i) => ({ x, ...hsl(tones[i] as string) })).filter(
      (c) => c.s > 0.2,
    )
    const close: string[] = []
    for (const [i, a] of coloured.entries()) {
      for (const b of coloured.slice(i + 1)) {
        const apart = Math.min(Math.abs(a.h - b.h), 360 - Math.abs(a.h - b.h))
        if (apart < 30) close.push(`${a.x} and ${b.x}: ${apart.toFixed(0)}° apart`)
      }
    }
    expect(close).toEqual([])
    const failures: string[] = []
    for (const x of TYPES) {
      for (const bg of BACKGROUNDS) {
        const surface = resolve(bg)
        const mark = contrast(resolve(`--event-${x}`), surface)
        if (mark < 3) failures.push(`--event-${x} on ${bg}: ${mark.toFixed(2)}`)
        // A chip sits on a month cell (--card) or the time grid (the page: --bg, --surface).
        if (!['--bg', '--surface', '--card'].includes(bg)) continue
        const tint = blend(resolve(`--event-${x}-glow`), surface)
        for (const word of ['--text', '--text2']) {
          const ratio = contrast(resolve(word), tint)
          if (ratio < 4.5)
            failures.push(`${word} on --event-${x}-glow over ${bg}: ${ratio.toFixed(2)}`)
        }
      }
    }
    expect(failures).toEqual([])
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
