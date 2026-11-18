// Translation key parity (STANDARDS §4.7): every locale file in src/i18n/ must have exactly
// the same keys as every other, and no empty values. P2-04 walk F7 (Q-T): every key the code
// names must exist in the locale files. Exits 1 on any problem.
//   node scripts/i18n-check.ts [locale dir] [source dir]
//
// The code's keys are the literal first arguments of t(...), $t(...) and i18n.global.t(...) in the
// .vue and .ts files under src/ (not specs, which may name a missing key on purpose). A key built
// at run time is checked by its literal part: `sales.status.${s}` needs keys under sales.status;
// t('errors.' + code) needs keys under errors. A key held in a variable is not seen.

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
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

function readLocales(dir: string): Record<string, Messages> {
  const files = readdirSync(dir).filter((file) => file.endsWith('.json'))
  const locales: Record<string, Messages> = {}
  for (const file of files) {
    locales[file.replace(/\.json$/, '')] = JSON.parse(
      readFileSync(join(dir, file), 'utf8'),
    ) as Messages
  }
  return locales
}

export function checkLocaleDir(dir: string): string[] {
  return checkLocales(readLocales(dir))
}

function sourceFiles(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) {
      if (name !== 'generated' && name !== 'node_modules' && name !== 'test') sourceFiles(path, out)
    } else if (/\.(vue|ts)$/.test(name) && !/\.(spec|test)\.ts$/.test(name)) {
      out.push(path)
    }
  }
  return out
}

// t('a.b'), t("a.b"), t(`a.${x}`), $t(...), i18n.global.t(...); not x.t(...) or format(...).
const CALL = /(?:^|[^\w$.]|\.global\.)\$?t\(\s*(?:'([^'\n]*)'|"([^"\n]*)"|`([^`]*)`)\s*(\+)?/g

/** The keys a source text names: exact keys, and prefixes (a key built at run time). */
export function keysInSource(text: string): { key: string; prefix: boolean }[] {
  const found: { key: string; prefix: boolean }[] = []
  for (const m of text.matchAll(CALL)) {
    const literal = m[1] ?? m[2]
    if (literal !== undefined) {
      // t('errors.' + code): the literal is the start of a key.
      found.push({ key: literal, prefix: m[4] === '+' || literal.endsWith('.') })
      continue
    }
    const template = m[3] ?? ''
    const dollar = template.indexOf('${')
    found.push(
      dollar === -1
        ? { key: template, prefix: false }
        : { key: template.slice(0, dollar), prefix: true },
    )
  }
  return found.filter((k) => k.key !== '' && /^[\w.-]+$/.test(k.key))
}

/** Returns a problem for every key the code names that a locale does not have. */
export function checkUsedKeys(localeDir: string, sourceDir: string): string[] {
  const locales = Object.entries(readLocales(localeDir)).map(
    ([name, messages]) => [name, [...flatten(messages).keys()]] as const,
  )
  const problems: string[] = []
  for (const file of sourceFiles(sourceDir).sort()) {
    const text = readFileSync(file, 'utf8')
    const where = relative(sourceDir, file)
    for (const { key, prefix } of keysInSource(text)) {
      for (const [name, keys] of locales) {
        const ok = prefix ? keys.some((k) => k.startsWith(key)) : keys.includes(key)
        if (!ok) {
          problems.push(
            prefix
              ? `${name}: no key starts with "${key}" (used in ${where})`
              : `${name}: missing key "${key}" (used in ${where})`,
          )
        }
      }
    }
  }
  return [...new Set(problems)]
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const dir = resolve(process.argv[2] ?? join(import.meta.dirname, '..', 'src', 'i18n'))
  const src = resolve(process.argv[3] ?? join(import.meta.dirname, '..', 'src'))
  const problems = [...checkLocaleDir(dir), ...checkUsedKeys(dir, src)]
  if (problems.length > 0) {
    console.error(`i18n:check failed (${problems.length} problem(s)) in ${dir}, code in ${src}:`)
    for (const problem of problems) console.error(`  - ${problem}`)
    process.exit(1)
  }
  console.log(
    `i18n:check passed: locales in ${dir} have identical keys and no empty values; every key the code in ${src} names exists.`,
  )
}
