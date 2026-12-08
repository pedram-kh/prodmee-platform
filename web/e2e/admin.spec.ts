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

  // Enrolment: the QR and the key; the first code; the recovery codes, once. P4 run 2 W3: the
  // console's sections are items under "Admin" in the left menu (no tab row).
  // P4 walk fixes Z1 (Pedram 2026-12-08): "Admin" is a nav item that expands its sections; closed
  // on Home until opened, then remembered.
  await expect(adminPage.getByTestId('nav-admin')).toHaveAttribute('aria-expanded', 'false')
  await adminPage.getByTestId('nav-admin').click()
  await expect(adminPage.getByTestId('nav-admin')).toHaveAttribute('aria-expanded', 'true')
  await adminPage.getByTestId('nav-admin-companies').click()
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
  // Seven since P4 run 3 (V4a, Pedram 2026-12-07): Content lists after Stories.
  await expect(adminPage.getByTestId('nav-admin-items').getByRole('link')).toHaveCount(7)
  await expect(adminPage.locator('[data-test^="admin-tab-"]')).toHaveCount(0)
  await shot(adminPage, info, 'p4r2-admin-menu')

  // Create a company for the owner (an existing account).
  const name = `E2E ${run.id}`
  await adminPage.getByTestId('admin-company-name').fill(name)
  await adminPage.getByTestId('admin-company-owner').fill(owner.email)
  await adminPage.getByTestId('admin-company-submit').click()
  const row = adminPage.getByTestId(`admin-company-${name}`)
  await expect(row).toBeVisible()
  await expectAccessible(adminPage)
  await shot(adminPage, info, '30-admin-companies')

  // The owner opens the new company: Sícala is on there.
  await page.goto('/')
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? `${name} · Propietario` : `${name} · Owner` })
  await expect(page.getByTestId('home-company')).toContainText(name)
  await expect(page.getByTestId('sicala-launcher')).toBeVisible()

  // The company: switch its Sícala flag off, read back; the owner, after a reload, has no Sícala
  // (P1-07 walk F2: the member's view, not only the console's read-back). Then on again.
  await row.getByTestId('admin-company-open').click()
  const flag = adminPage.getByTestId('admin-company-flag-sicala.enabled').getByRole('switch')
  await expect(flag).toHaveAttribute('aria-checked', 'true')
  await flag.click()
  await expect(adminPage.getByText(/sicala\.enabled/).last()).toBeVisible()
  await expect(flag).toHaveAttribute('aria-checked', 'false')
  await page.reload()
  await expect(page.getByTestId('home-company')).toContainText(name)
  await expect(page.getByTestId('sicala-launcher')).toHaveCount(0)

  // The cause of F2: right after a sign-in no company is stored, so the personal status (always
  // on) is asked first. A second browser with the owner's token and no stored company (as after a
  // sign-in, without spending one of the minute's sign-in codes); the personal answer, held back
  // so it arrives after the company's, must not bring Sícala back, then or after a reload.
  const token = await page.evaluate(() => localStorage.getItem('prodmee.token'))
  const ownerBrowser = await secondPerson(browser, info)
  await ownerBrowser.addInitScript((value) => {
    if (sessionStorage.getItem('e2e.seeded')) return
    localStorage.setItem('prodmee.token', String(value))
    localStorage.removeItem('prodmee.company')
    sessionStorage.setItem('e2e.seeded', '1')
  }, token)
  const fresh = await ownerBrowser.newPage()
  await fresh.route('**/api/v1/me/sicala', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 1500))
    await route.continue()
  })
  const personalAnswer = fresh.waitForResponse((r) => r.url().endsWith('/api/v1/me/sicala'))
  await fresh.goto('/')
  await fresh
    .getByTestId('company-switcher')
    .selectOption({ label: es ? `${name} · Propietario` : `${name} · Owner` })
  await expect(fresh.getByTestId('home-company')).toContainText(name)
  await personalAnswer
  await expect(fresh.getByTestId('sicala-launcher')).toHaveCount(0)
  await fresh.reload()
  await expect(fresh.getByTestId('home-company')).toContainText(name)
  await expect(fresh.getByTestId('sicala-launcher')).toHaveCount(0)
  await ownerBrowser.close()

  // On again from the Flags tab, where every company has its own switch (walk F7); the company's
  // page then shows the same state, and the owner has Sícala back.
  const companyUrl = adminPage.url()
  await adminPage.getByTestId('nav-admin-flags').click()
  const listed = adminPage
    .getByTestId('admin-flag-companies-sicala.enabled')
    .getByRole('switch', { name, exact: true })
  await expect(listed).toHaveAttribute('aria-checked', 'false')
  await listed.click()
  await expect(listed).toHaveAttribute('aria-checked', 'true')
  await expectAccessible(adminPage)
  await shot(adminPage, info, '33-admin-flags')
  await adminPage.goto(companyUrl)
  await expect(flag).toHaveAttribute('aria-checked', 'true')
  await expect(adminPage.getByTestId('nav-admin-companies')).toHaveAttribute('aria-current', 'page')
  await page.reload()
  await expect(page.getByTestId('sicala-launcher')).toBeVisible()
  await expectAccessible(adminPage)
  await shot(adminPage, info, '31-admin-company')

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

  // The owner's page in the console: the companies that block disabling the account are marked
  // (walk F4), the column is "Membership" (F5), a table with rows shows no empty message (F3), and
  // the Users item is highlighted (F6; the menu item since P4 run 2 W3).
  await adminPage.getByTestId('nav-admin-users').click()
  await adminPage.getByTestId('admin-users-search').fill(owner.email)
  await adminPage.getByTestId('admin-users-search').press('Enter')
  await adminPage.getByTestId(`admin-user-${owner.email}`).getByTestId('admin-user-open').click()
  const companiesTable = adminPage.getByTestId('admin-user-companies')
  await expect(companiesTable.getByRole('row', { name: new RegExp(name) })).toContainText(
    es ? 'Última propietaria' : 'Last owner',
  )
  await expect(companiesTable.getByRole('columnheader').last()).toHaveText(
    es ? 'Membresía' : 'Membership',
  )
  await expect(adminPage.getByTestId('table-empty')).toHaveCount(0)
  await expect(adminPage.getByTestId('nav-admin-users')).toHaveAttribute('aria-current', 'page')
  await expectAccessible(adminPage)
  await shot(adminPage, info, '34-admin-user')

  // A second admin device signs the first one out.
  const second = await secondPerson(browser, info)
  const otherPage = await second.newPage()
  await otherPage.goto('/')
  await signInByCode(otherPage, admin.email, admin.locale)
  await expect(otherPage.getByTestId('greeting')).toBeVisible()

  // TD-052 (P2-01, C4): this new device must pass the second factor. Once the code is accepted,
  // the Companies list is there, without a reload (it used to stay empty until one).
  await otherPage.goto('/admin/companies')
  await expect(otherPage.getByTestId('second-factor-form')).toBeVisible()
  const companiesListed = otherPage.waitForResponse(
    (r) =>
      /\/api\/v1\/admin\/companies(\?|$)/.test(r.url()) &&
      r.request().method() === 'GET' &&
      r.status() === 200,
  )
  await otherPage.getByTestId('second-factor-code').fill(totp(key, 1))
  await otherPage.getByTestId('second-factor-submit').click()
  await companiesListed
  await expect(otherPage.getByTestId(`admin-company-${name}`)).toBeVisible()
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
