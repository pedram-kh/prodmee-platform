import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

import {
  MemberResourceStatus,
  PitchRequestStatus,
  TalentCandidateRequestStatus,
  V1GreenlightIndexStatus,
} from '@/api/generated/prodmee'
import en from '@/i18n/en.json'
import es from '@/i18n/es.json'
import { STATUS, statusEntry } from './status'

/*
 * CH-001 part 4: every status value the app shows is in the ONE table (status.ts), with a tone and a
 * label in both languages; no status ships as a bare coloured chip.
 */
const get = (o: unknown, path: string): unknown =>
  path.split('.').reduce<unknown>((x, k) => (x as Record<string, unknown> | undefined)?.[k], o)
const keysOf = (path: string) => Object.keys(get(en, path) as Record<string, unknown>)
const src = join(__dirname, '..', '..')

function vueFiles(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) vueFiles(path, out)
    else if (name.endsWith('.vue')) out.push(path)
  }
  return out
}

describe('the status table', () => {
  it("has every value of the API's own status lists", () => {
    const missing: string[] = []
    for (const [kind, values] of [
      ['pitch', Object.values(PitchRequestStatus)],
      ['shortlist', Object.values(TalentCandidateRequestStatus)],
      ['member', Object.values(MemberResourceStatus)],
      // P3: the greenlight pipeline's statuses (the Greenlight page's filter lists them).
      ['greenlight', Object.values(V1GreenlightIndexStatus)],
    ] as const) {
      for (const v of values) if (!statusEntry(`${kind}.${v}`)) missing.push(`${kind}.${v}`)
    }
    expect(missing).toEqual([])
  })

  it('has every status the app labels (the label lists in the translations)', () => {
    const missing: string[] = []
    for (const [kind, path] of [
      ['pitch', 'sales.status'],
      ['shortlist', 'shortlist.statuses'],
      ['partnership', 'partners.status'],
      ['member', 'members.status'],
      ['company', 'admin.companyStatus'],
      ['user', 'admin.userStatus'],
      ['health', 'health.status'],
      ['document', 'documents.reading'],
      ['transcription', 'documents.transcribe.stopped'],
      ['greenlight', 'greenlight.statuses'],
      ['greenlightVote', 'greenlight.votes'],
      ['greenlightScore', 'greenlight.scores'],
      ['greenlightResult', 'greenlight.results'],
      ['greenlightProgress', 'greenlight.progress'],
    ] as const) {
      for (const v of keysOf(path)) if (!statusEntry(`${kind}.${v}`)) missing.push(`${kind}.${v}`)
    }
    // The document marks the list shows (Client-visible, Internal, Checking, Current, Superseded).
    for (const k of [
      'document.clientVisible',
      'document.internal',
      'document.processing',
      'document.current',
      'document.currentPinned',
      'document.superseded',
      'ai.suggestion',
      'transcription.running',
    ])
      if (!statusEntry(k)) missing.push(k)
    expect(missing).toEqual([])
  })

  it("every label exists in English and Spanish; Sícala's own marks use the ai tone", () => {
    const missing: string[] = []
    for (const [kind, group] of Object.entries(STATUS)) {
      for (const [value, entry] of Object.entries(group)) {
        for (const [lang, file] of [
          ['en', en],
          ['es', es],
        ] as const)
          if (typeof get(file, entry.label) !== 'string')
            missing.push(`${lang} ${kind}.${value}: ${entry.label}`)
      }
    }
    expect(missing).toEqual([])
    expect([
      STATUS.ai.suggestion.tone,
      STATUS.document.transcribed.tone,
      STATUS.transcription.running.tone,
    ]).toEqual(['ai', 'ai', 'ai'])
  })

  it('no status is shown as a bare coloured chip: no status label is passed to PmBadge by hand', () => {
    const labels = new Set(
      Object.values(STATUS).flatMap((g) => Object.values(g).map((x) => x.label)),
    )
    const offences: string[] = []
    for (const file of vueFiles(src)) {
      const text = readFileSync(file, 'utf8')
      for (const m of text.matchAll(/<PmBadge\b[^>]*>([\s\S]*?)<\/PmBadge\s*>/g)) {
        for (const key of (m[1] ?? '').matchAll(/t\(\s*['`]([\w.]+)/g)) {
          if (labels.has(key[1] as string) && !/status=/.test(m[0]))
            offences.push(`${file.replace(src, '')}: ${key[1]}`)
        }
      }
    }
    expect(offences).toEqual([])
  })

  it('the accent is not a status tone; pitch and user tones as ruled (CH-001 part 4)', () => {
    const tones = Object.values(STATUS).flatMap((g) =>
      Object.values(g).map((x) => x.tone as string),
    )
    expect(tones).not.toContain('accent')
    expect([STATUS.pitch.in_review.tone, STATUS.pitch.negotiation.tone]).toEqual([
      'info',
      'warning',
    ])
    expect([STATUS.user.disabled.tone, STATUS.member.disabled.tone]).toEqual(['neutral', 'neutral'])
    expect([
      STATUS.company.suspended.tone,
      STATUS.partnership.declined.tone,
      STATUS.health.failing.tone,
    ]).toEqual(['danger', 'danger', 'danger'])
  })

  it('greenlight tones as planned (P3); passed reads "Not approved" in both languages', () => {
    expect(
      Object.fromEntries(
        (['greenlight', 'greenlightVote', 'greenlightScore', 'greenlightResult'] as const).map(
          (k) => [k, Object.fromEntries(Object.entries(STATUS[k]).map(([v, x]) => [v, x.tone]))],
        ),
      ),
    ).toEqual({
      greenlight: { open: 'info', greenlit: 'success', passed: 'danger' },
      greenlightVote: { yes: 'success', no: 'danger', abstain: 'neutral', waiting: 'warning' },
      greenlightScore: { strong: 'success', ok: 'warning', weak: 'danger' },
      greenlightResult: { pass: 'success', flag: 'warning', na: 'neutral' },
    })
    expect(get(en, STATUS.greenlight.passed.label)).toBe('Not approved')
    expect(get(es, STATUS.greenlight.passed.label)).toBe('No aprobado')
    expect(get(en, STATUS.greenlight.open.label)).toBe('In progress')
  })
})
