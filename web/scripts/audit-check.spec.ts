import { describe, expect, it } from 'vitest'

import { checkAudit, downloadFailed, type AuditException } from './audit-check'

// The three behaviours the ruling asks for (P2-03, 2026-11-17), on npm audit's own report shape.
const picomatch = {
  severity: 'high',
  via: [
    {
      source: 1247710,
      name: 'picomatch',
      url: 'https://github.com/advisories/GHSA-fc5q-39xc-vjpf',
      severity: 'high',
      range: '<=4.0.7',
    },
  ],
}
const report = {
  vulnerabilities: { picomatch, vite: { severity: 'high', via: ['picomatch', 'tinyglobby'] } },
}
const exception: AuditException = {
  id: 'GHSA-fc5q-39xc-vjpf',
  package: 'picomatch',
  reason: 'r',
  evidence: 'e',
  added: '2026-11-17',
  reviewBy: '2026-12-01',
}

describe('audit:check', () => {
  it('applies a listed exception before its review date, and says so', () => {
    expect(checkAudit(report, [exception], '2026-11-17')).toEqual({
      problems: [],
      applied: [
        'exception applied: GHSA-fc5q-39xc-vjpf in picomatch (high), added 2026-11-17, review by 2026-12-01',
      ],
      unused: [],
    })
    expect(checkAudit(report, [exception], '2026-12-01').problems).toEqual([])
  })

  it('fails on any advisory not listed (another id, or the same id in another package)', () => {
    const other = {
      vulnerabilities: {
        ...report.vulnerabilities,
        axios: {
          severity: 'moderate',
          via: [
            {
              name: 'axios',
              url: 'https://github.com/advisories/GHSA-aaaa-bbbb-cccc',
              severity: 'moderate',
            },
          ],
        },
      },
    }
    expect(checkAudit(other, [exception], '2026-11-17').problems).toEqual([
      'moderate advisory GHSA-aaaa-bbbb-cccc in axios is not an accepted exception (https://github.com/advisories/GHSA-aaaa-bbbb-cccc)',
    ])
    expect(checkAudit(report, [], '2026-11-17').problems).toHaveLength(1)
    expect(
      checkAudit(report, [{ ...exception, package: 'micromatch' }], '2026-11-17').problems,
    ).toHaveLength(1)
  })

  it('fails when a listed exception is past its review date', () => {
    expect(checkAudit(report, [exception], '2026-12-02').problems).toEqual([
      'the exception for GHSA-fc5q-39xc-vjpf in picomatch was due for review on 2026-12-01',
    ])
  })

  it('fails when the report cannot be read; a clean audit passes and names an exception no longer needed', () => {
    expect(checkAudit({ error: 'offline' }, [exception], '2026-11-17').problems).toEqual([
      'the npm audit report could not be read',
    ])
    expect(checkAudit({ vulnerabilities: {} }, [exception], '2026-11-17')).toEqual({
      problems: [],
      applied: [],
      unused: ['exception no longer needed: GHSA-fc5q-39xc-vjpf in picomatch; remove it'],
    })
  })
})

// Ruling R3 (2026-12-05): only a failed DOWNLOAD may be retried; a finding never is.
describe('downloadFailed', () => {
  it('is true for a network error or an HTTP 5xx from the registry', () => {
    for (const code of [
      'E502',
      'E503',
      'ENOTFOUND',
      'ECONNRESET',
      'ETIMEDOUT',
      'EAI_AGAIN',
      'ECONNREFUSED',
    ]) {
      expect(downloadFailed({ error: { code } }), code).toBe(true)
    }
  })
  it('is false for a finding, a 4xx, or a report that is not an error', () => {
    expect(downloadFailed(report)).toBe(false)
    expect(downloadFailed({ error: { code: 'E404' } })).toBe(false)
    expect(downloadFailed({ error: { code: 'E401' } })).toBe(false)
    expect(downloadFailed({ error: 'not JSON' })).toBe(false)
    expect(downloadFailed({ vulnerabilities: {} })).toBe(false)
    expect(downloadFailed({ error: { code: 'E502' }, vulnerabilities: {} })).toBe(false)
  })
})
