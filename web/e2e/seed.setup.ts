// A fresh e2e database and accounts for this run, through the real commands (inventory I5).
import { mkdirSync, writeFileSync } from 'node:fs'

import { RUN_FILE, artisan, expect, test, type Run } from './support'

test('the e2e API reads no .env file: only the empty environment file and the variables set', () => {
  // Structural proof for the e2e environment fix: Laravel's environment file is the Pest
  // suite's empty one, never api/.env.
  const file = artisan('tinker', '--execute=echo app()->environmentFilePath();').trim()
  expect(file.endsWith('/api/tests/environment.empty'), file).toBe(true)
})

test('seed a fresh database with one owner per project and two companies each', () => {
  artisan('migrate', '--force') // creates prodmee_e2e on first use
  artisan('migrate:fresh', '--force')
  // The e2e cache database holds the rate-limit counters: start each run from zero, so local
  // runs back to back stay under P1-01's per-IP code limit (the limit itself is unchanged).
  artisan('cache:clear')
  // The files bucket's CORS rule: the e2e web origin only, POST and GET (P1-04, P12 = A).
  artisan('storage:cors')
  // Sícala's price table (P1-06): usage rows need a price for every model.
  artisan('sicala:prices')
  // CH-012: the content marketplace is behind `content.enabled`, off by default everywhere. This e2e
  // database turns it on, so the content specs test it as built; content-flag.spec.ts turns it off
  // and on again.
  artisan('feature:set', 'content.enabled', 'on')

  const id = Date.now().toString(36)
  const run: Run = { id, owners: {}, people: {}, partners: {} }
  // Desktop runs in English and phone in Spanish (P10); screenshot runs can swap them.
  const swap = process.env.PRODMEE_E2E_SWAP_LOCALES === '1'
  for (const [project, locale, name] of [
    ['desktop', swap ? 'es' : 'en', 'Ana García'],
    ['phone', swap ? 'en' : 'es', 'Ana Ruiz'],
  ] as const) {
    const email = `owner-${project}-${id}@example.test`
    artisan('user:create', `--email=${email}`, `--name=${name}`, `--locale=${locale}`)
    const acme = artisan('company:create', '--name=Acme Films', `--owner-email=${email}`)
    artisan('company:create', '--name=Beta Studio', `--owner-email=${email}`)
    run.owners[project] = { email, name, locale }
    // P2-02 (P15 = A): a member and an external of this Acme, through company:add-member.
    const slug = acme.match(/\|\s*slug\s*\|\s*([a-z0-9-]+)\s*\|/)?.[1]
    expect(slug, "the new company's slug in company:create's output").toBeTruthy()
    const person = (role: 'member' | 'external', who: string) => {
      const account = { email: `${role}-${project}-${id}@example.test`, name: who, locale }
      artisan('user:create', `--email=${account.email}`, `--name=${who}`, `--locale=${locale}`)
      artisan(
        'company:add-member',
        `--company=${slug!}`,
        `--email=${account.email}`,
        `--role=${role}`,
      )
      return account
    }
    run.people![project] = {
      member: person('member', 'Mia Moreno'),
      external: person('external', 'Gus Guerra'),
    }
    // P2-02 half 2 (C11): Gamma Pictures and its owner, who is never a member of Acme.
    const gamma = { email: `gamma-${project}-${id}@example.test`, name: 'Gala Ortiz', locale }
    artisan('user:create', `--email=${gamma.email}`, `--name=${gamma.name}`, `--locale=${locale}`)
    artisan('company:create', '--name=Gamma Pictures', `--owner-email=${gamma.email}`)
    run.partners![project] = gamma
  }
  // A platform admin (P1-07): user:create --platform-admin opens second-factor enrolment for 24 hours.
  const admin = { email: `admin-${id}@example.test`, name: 'Ops Admin', locale: swap ? 'es' : 'en' }
  artisan(
    'user:create',
    `--email=${admin.email}`,
    `--name=${admin.name}`,
    `--locale=${admin.locale}`,
    '--platform-admin',
  )
  run.admin = admin
  mkdirSync('e2e/.run', { recursive: true })
  writeFileSync(RUN_FILE, JSON.stringify(run, null, 2))
})
