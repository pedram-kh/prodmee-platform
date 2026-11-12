// D10: sign in by code (test 27). Each project's owner signs in once; the browser storage (the
// token) is saved and reused, so a full run asks for only a few codes (P1-01's per-IP limit).
import { mkdirSync } from 'node:fs'

import { expect, expectAccessible, guard, readRun, shot, signInByCode, test } from './support'

for (const project of ['desktop', 'phone'] as const) {
  test(`sign in by code (${project} owner)`, async ({ page }, info) => {
    const owner = readRun().owners[project]!
    const checks = guard(page)
    if (project === 'phone') await page.setViewportSize({ width: 375, height: 812 })
    await page.goto('/')
    await expect(page).toHaveURL(/\/login/)
    // Before signing in the page is in English; the C1 tagline is the door gate's, verbatim.
    await expect(page.getByTestId('tagline')).toHaveText('One platform · three doors')
    if (owner.locale === 'es') {
      await page.getByTestId('locale-es').click()
      await expect(page.getByTestId('tagline')).toHaveText('Una plataforma · tres puertas')
    }
    await expectAccessible(page)
    await shot(page, info, '01-login', { project, locale: owner.locale })

    await signInByCode(page, owner.email, owner.locale)
    await expect(page.getByTestId('greeting')).toBeVisible()
    await checks.assertClean()

    mkdirSync('e2e/.auth', { recursive: true })
    await page.context().storageState({ path: `e2e/.auth/${project}.json` })
  })
}
