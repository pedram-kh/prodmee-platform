// P1-07 (D2–D6, D9): the platform admin console end to end, desktop only (two admin sign-ins). The admin signs in, enrols a real second factor (the TOTP is
// computed from the key on screen, as an app would), creates a company for the owner, switches its
// Sícala flag (read back), suspends it (the owner, in it, is refused at once) and reactivates it.
// A second admin device then signs the first one out, which is refused at once.
import {
  artisan,
  expect,
  expectAccessible,
  guard,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
  totp,
} from './support'

test('admin: enrol, create, flag, suspend and reactivate; sign out another device', async ({
  page,
  browser,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'Desktop only: two admin sign-ins per run.')
  const run = readRun()
  const admin = run.admin!
  const owner = run.owners['desktop']!
  const es = admin.locale === 'es'

  // The suite already asks for six sign-in codes a minute from one IP, P1-01's per-IP limit. Like
  // the seed, start this spec's counters from zero (the e2e cache holds them); the limit itself is
  // unchanged.
  artisan('cache:clear')

  const first = await secondPerson(browser, info)
  const adminPage = await first.newPage()
  const checks = guard(adminPage)
  await adminPage.goto('/')
  await signInByCode(adminPage, admin.email, admin.locale)
  await expect(adminPage.getByTestId('greeting')).toBeVisible()

  // Enrolment: the QR and the key; the first code; the recovery codes, once.
  await adminPage.getByTestId('nav-admin').click()
  const key = (await adminPage.getByTestId('second-factor-key').textContent())!.trim()
  expect(key).toMatch(/^[A-Z2-7]{32}$/)
  await expect(adminPage.locator('[data-test="second-factor-setup"] img')).toBeVisible()
  await expectAccessible(adminPage)
  await shot(adminPage, info, '29-admin-enrol')
  await adminPage.getByTestId('second-factor-code').fill(totp(key))
  await adminPage.getByTestId('second-factor-confirm').click()
  await expect(adminPage.getByTestId('recovery-codes').locator('li')).toHaveCount(10)
  await adminPage.getByTestId('recovery-saved').click()
  await expect(adminPage.getByTestId('admin-companies')).toBeVisible()

  // Create a company for the owner (an existing account).
  const name = `E2E ${run.id}`
  await adminPage.getByTestId('admin-company-name').fill(name)
  await adminPage.getByTestId('admin-company-owner').fill(owner.email)
  await adminPage.getByTestId('admin-company-submit').click()
  const row = adminPage.getByTestId(`admin-company-${name}`)
  await expect(row).toBeVisible()
  await expectAccessible(adminPage)
  await shot(adminPage, info, '30-admin-companies')

  // The company: switch its Sícala flag off and on, read back.
  await row.getByTestId('admin-company-open').click()
  const flag = adminPage.getByTestId('admin-company-flag-sicala.enabled').locator('input')
  await expect(flag).toBeChecked()
  await flag.uncheck()
  await expect(adminPage.getByText(/sicala\.enabled/).last()).toBeVisible()
  await expect(flag).not.toBeChecked()
  await flag.check()
  await expect(flag).toBeChecked()
  await expectAccessible(adminPage)
  await shot(adminPage, info, '31-admin-company')

  // The owner opens the new company.
  await page.goto('/')
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? `${name} · Propietario` : `${name} · Owner` })
  await expect(page.getByTestId('home-company')).toContainText(name)

  // Suspend: the owner is refused at the next request.
  await adminPage.getByTestId('admin-company-suspend').click()
  await adminPage.getByTestId('confirm-ok').click()
  await expect(adminPage.getByTestId('admin-company-status')).toHaveText(
    es ? 'Suspendida' : 'Suspended',
  )
  await page.reload()
  await expect(page.getByTestId('company-lost')).toBeVisible()

  // Reactivate: the owner can choose it again.
  await adminPage.getByTestId('admin-company-reactivate').click()
  await adminPage.getByTestId('confirm-ok').click()
  await expect(adminPage.getByTestId('admin-company-status')).toHaveText(es ? 'Activa' : 'Active')
  await page.reload()
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? `${name} · Propietario` : `${name} · Owner` })
  await expect(page.getByTestId('home-company')).toContainText(name)

  // A second admin device signs the first one out.
  const second = await secondPerson(browser, info)
  const otherPage = await second.newPage()
  await otherPage.goto('/')
  await signInByCode(otherPage, admin.email, admin.locale)
  await expect(otherPage.getByTestId('greeting')).toBeVisible()
  await otherPage.goto('/account/security')
  await expect(otherPage.getByTestId('devices').locator('tbody tr')).toHaveCount(2)
  await otherPage.getByTestId('device-other').getByTestId('device-sign-out').click()
  await expect(otherPage.getByTestId('devices').locator('tbody tr')).toHaveCount(1)
  await adminPage.goto('/admin/companies')
  await expect(adminPage).toHaveURL(/\/login/)

  await checks.assertClean()
  await first.close()
  await second.close()
})
