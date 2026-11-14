// P1-07 (D6): Settings → Security from the user menu, with the owner's saved session (no new
// sign-in code): this device marked, your companies, and the last owner refused when leaving.
// Sign-in history shows the device. The sidebar head shows "Powered by" under the company.
import { expect, expectAccessible, guard, openSidebar, readRun, shot, test } from './support'

test('security: devices, your companies, leaving as the last owner; sign-in history shows the device', async ({
  page,
}, info) => {
  const owner = readRun().owners[info.project.name]!
  const es = owner.locale === 'es'
  const checks = guard(page)

  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('powered-by')).toBeVisible()
  await page.getByTestId('user-menu').click()
  await page.getByRole('menuitem', { name: es ? 'Seguridad' : 'Security' }).click()

  const devices = page.getByTestId('devices')
  await expect(devices.getByTestId('device-current')).toBeVisible()
  await expect(devices.getByTestId('device-current')).toContainText(/Chrome/)
  const companies = page.getByTestId('my-companies')
  await expect(companies).toContainText('Acme Films')
  await expect(companies).toContainText('Beta Studio')
  await expectAccessible(page)
  await shot(page, info, '32-security')

  // The owner is the only owner of Beta Studio: leaving is refused, and nothing changes.
  await page.getByTestId('leave-Beta Studio').click()
  await page.getByTestId('confirm-ok').click()
  await expect(
    page.getByText(es ? 'Eres el último propietario' : 'You are the last owner', { exact: false }),
  ).toBeVisible()
  await expect(companies).toContainText('Beta Studio')

  await page.goto('/account/sign-ins')
  await expect(page.getByTestId('sign-in-where').first()).toContainText(/Chrome/)

  await checks.assertClean()
})
