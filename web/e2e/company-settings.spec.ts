// P1-04 (D6, D8, P11, P15): the owner opens Settings from the nav, uploads a logo through the
// browser straight to SeaweedFS, sees it on the page and beside the company switcher.
import {
  FIXTURES,
  expect,
  expectAccessible,
  guard,
  imageFacts,
  openSidebar,
  shot,
  test,
} from './support'

test('company settings: upload a logo; it shows on the page and beside the switcher', async ({
  page,
}, info) => {
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)

  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Beta Studio · Propietario' : 'Beta Studio · Owner' })
  // Owners see Settings in the nav (P15 = A).
  await page.getByTestId('nav-settings').click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(
    es ? 'Ajustes de la empresa' : 'Company settings',
  )
  await expect(page.getByTestId('settings-name')).toHaveValue('Beta Studio')

  await page.getByTestId('image-input').setInputFiles(`${FIXTURES}logo.png`)
  const preview = page.getByTestId('logo-preview')
  await expect(preview).toBeVisible({ timeout: 30_000 })
  expect(await imageFacts(page, preview)).toEqual({ webp: true, exif: false, type: 'image/webp' })
  await expectAccessible(page)
  await shot(page, info, '16-company-settings')

  // The switcher shows the logo once the company list is reloaded.
  await openSidebar(page)
  await expect(page.getByTestId('company-logo')).toBeVisible()
  await checks.assertClean()
})
