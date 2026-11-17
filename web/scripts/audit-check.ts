// Production npm audit with listed exceptions (P2-03, ruling of 2026-11-17, TD-006). Runs
// `npm audit --omit=dev --json` and fails (exit 1) when:
//   - any advisory is not listed in audit-exceptions.json (by advisory id and package);
//   - a listed exception is past its reviewBy date (UTC);
//   - the audit cannot be read.
// It prints each exception it applies, and any listed one no longer needed.
//   node scripts/audit-check.ts [--exceptions <file>] [--today YYYY-MM-DD]   (the options are for dry runs)
// It replaces a plain `npm audit --omit=dev` in the gate board and in CI; it is not a way to turn
// the gate off: an empty exception list behaves exactly like the plain audit.

import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

export interface AuditException {
  id: string
  package: string
  reason: string
  evidence: string
  added: string
  reviewBy: string
}

interface Advisory {
  id: string
  package: string
  severity: string
  url: string
}

interface AuditReport {
  vulnerabilities?: Record<string, { via?: unknown[]; severity?: string }>
  error?: unknown
}

/** Every advisory in an `npm audit --json` report (the packages that only depend on one are its paths). */
export function advisories(report: AuditReport): Advisory[] {
  const found = new Map<string, Advisory>()
  for (const [name, vulnerability] of Object.entries(report.vulnerabilities ?? {})) {
    for (const via of vulnerability.via ?? []) {
      if (typeof via !== 'object' || via === null) continue
      const v = via as { url?: string; name?: string; severity?: string; source?: number }
      const id = v.url?.match(/GHSA-[a-z0-9-]+/i)?.[0] ?? `npm-${v.source ?? 'unknown'}`
      const pkg = v.name ?? name
      found.set(`${id}:${pkg}`, {
        id,
        package: pkg,
        severity: v.severity ?? vulnerability.severity ?? 'unknown',
        url: v.url ?? '',
      })
    }
  }
  return [...found.values()]
}

export interface AuditResult {
  problems: string[]
  applied: string[]
  unused: string[]
}

export function checkAudit(
  report: AuditReport,
  exceptions: AuditException[],
  today: string,
): AuditResult {
  const problems: string[] = []
  const applied: string[] = []
  if (report.error !== undefined || report.vulnerabilities === undefined) {
    return { problems: ['the npm audit report could not be read'], applied, unused: [] }
  }
  const used = new Set<AuditException>()
  for (const advisory of advisories(report)) {
    const exception = exceptions.find((e) => e.id === advisory.id && e.package === advisory.package)
    if (!exception) {
      problems.push(
        `${advisory.severity} advisory ${advisory.id} in ${advisory.package} is not an accepted exception (${advisory.url})`,
      )
      continue
    }
    used.add(exception)
    if (today > exception.reviewBy) {
      problems.push(
        `the exception for ${exception.id} in ${exception.package} was due for review on ${exception.reviewBy}`,
      )
      continue
    }
    applied.push(
      `exception applied: ${exception.id} in ${exception.package} (${advisory.severity}), added ${exception.added}, review by ${exception.reviewBy}`,
    )
  }
  const unused = exceptions
    .filter((e) => !used.has(e))
    .map((e) => `exception no longer needed: ${e.id} in ${e.package}; remove it`)
  return { problems, applied, unused }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const root = resolve(fileURLToPath(new URL('..', import.meta.url)))
  const option = (name: string) => {
    const at = process.argv.indexOf(name)
    return at > 0 ? process.argv[at + 1] : undefined
  }
  const file = option('--exceptions') ?? resolve(root, 'audit-exceptions.json')
  const listed = JSON.parse(readFileSync(file, 'utf8')) as {
    exceptions: AuditException[]
  }
  let raw: string
  try {
    raw = execFileSync('npm', ['audit', '--omit=dev', '--json'], { cwd: root, encoding: 'utf8' })
  } catch (error) {
    // npm audit exits 1 when it finds anything; its report is still on stdout.
    raw = String((error as { stdout?: string }).stdout ?? '')
  }
  let report: AuditReport
  try {
    report = JSON.parse(raw) as AuditReport
  } catch {
    report = { error: 'not JSON' }
  }
  const today = option('--today') ?? new Date().toISOString().slice(0, 10)
  const { problems, applied, unused } = checkAudit(report, listed.exceptions, today)
  for (const line of [...applied, ...unused]) console.log(line)
  if (problems.length) {
    for (const problem of problems) console.error(`audit:check FAILED: ${problem}`)
    process.exit(1)
  }
  console.log(
    `audit:check passed: ${advisories(report).length} advisory(ies), all accepted exceptions (${today})`,
  )
}
