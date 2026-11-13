// D10: switch company (test 29). X-Company follows the switcher; Team shows that company.
import { expect, expectAccessible, expectOverlay, guard, openSidebar, shot, test } from './support'

test('switch company', async ({ page }, info) => {
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  const sent: string[] = []
  page.on('request', (r) => {
    if (r.url().includes('/api/v1/company')) sent.push(r.headers()['x-company'] ?? '')
  })

  await page.goto('/')
  await openSidebar(page)
  const switcher = page.getByTestId('company-switcher')
  // TD-025 (P1-04): two companies, none chosen yet: the switcher and home say what to do.
  await expect(switcher.locator('option:checked')).toHaveText(
    es ? 'Elige una empresa' : 'Choose a company',
  )
  await expect(page.getByTestId('choose-company')).toBeVisible()
  const owner = es ? 'Propietario' : 'Owner'
  await expect(switcher.locator('option', { hasText: `Acme Films · ${owner}` })).toHaveCount(1)
  await expect(switcher.locator('option', { hasText: `Beta Studio · ${owner}` })).toHaveCount(1)
  await expectAccessible(page)
  await shot(page, info, '02-home-sidebar')
  if (info.project.name === 'phone') {
    // F6: the drawer is opaque and above the page, and clear of the ☰ that opened it.
    await expectOverlay(page, page.getByTestId('drawer'), { name: 'drawer' })
  }

  // F5/F6: the user menu opens on its own surface, above the nav it covers, below its trigger.
  const userRow = page.getByTestId('user-menu')
  await userRow.click()
  const menu = page.getByRole('menu')
  await expectOverlay(page, menu, {
    name: 'user menu',
    trigger: userRow,
    covers: [page.getByTestId('nav-home')],
  })
  await expectAccessible(page)
  await shot(page, info, '13-user-menu')
  await page.keyboard.press('Escape')
  await expect(menu).toBeHidden()

  const beta = await switcher.locator('option', { hasText: 'Beta Studio' }).getAttribute('value')
  await switcher.selectOption(beta!)
  await expect(page.getByTestId('home-company')).toContainText('Beta Studio')
  // The title is static, so wait for the page's own API call before reading the headers sent.
  const members = page.waitForResponse((r) => r.url().includes('/api/v1/company/members'))
  await page.goto('/members')
  await members
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(es ? 'Equipo' : 'Team')
  expect(sent.length).toBeGreaterThan(0)
  expect(new Set(sent)).toEqual(new Set([beta]))
  await shot(page, info, '03-team-beta')

  await page.goto('/status')
  await expect(page.getByTestId('overall')).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '12-status')
  await checks.assertClean()
})
