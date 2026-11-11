// Translation key parity (STANDARDS §4.7): every locale file in src/i18n/ must have exactly
// the same keys as every other, and no empty values. Exits 1 on any problem.
//   node scripts/i18n-check.ts [dir]

import { readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

type Messages = { [key: string]: string | Messages }

function flatten(messages: Messages, prefix = ''): Map<string, string> {
  const out = new Map<string, string>()
  for (const [key, value] of Object.entries(messages)) {
    const path = prefix ? `${prefix}.${key}` : key
    if (typeof value === 'string') {
      out.set(path, value)
    } else {
      for (const [k, v] of flatten(value, path)) out.set(k, v)
    }
  }
  return out
}

/** Returns a list of problems; an empty list means the locales match. */
export function checkLocales(locales: Record<string, Messages>): string[] {
  const problems: string[] = []
  const flat = Object.entries(locales).map(([name, messages]) => [name, flatten(messages)] as const)

  if (flat.length < 2) {
    problems.push(`expected at least two locales, found ${flat.length}`)
  }

  const allKeys = new Set<string>()
  for (const [, keys] of flat) for (const key of keys.keys()) allKeys.add(key)

  for (const [name, keys] of flat) {
    for (const key of [...allKeys].sort()) {
      const value = keys.get(key)
      if (value === undefined) {
        problems.push(`${name}: missing key "${key}"`)
      } else if (value.trim() === '') {
        problems.push(`${name}: empty value for "${key}"`)
      }
    }
  }

  return problems
}

export function checkLocaleDir(dir: string): string[] {
  const files = readdirSync(dir).filter((file) => file.endsWith('.json'))
  const locales: Record<string, Messages> = {}
  for (const file of files) {
    locales[file.replace(/\.json$/, '')] = JSON.parse(
      readFileSync(join(dir, file), 'utf8'),
    ) as Messages
  }
  return checkLocales(locales)
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const dir = resolve(process.argv[2] ?? join(import.meta.dirname, '..', 'src', 'i18n'))
  const problems = checkLocaleDir(dir)
  if (problems.length > 0) {
    console.error(`i18n:check failed (${problems.length} problem(s)) in ${dir}:`)
    for (const problem of problems) console.error(`  - ${problem}`)
    process.exit(1)
  }
  console.log(`i18n:check passed: locales in ${dir} have identical keys and no empty values.`)
}
