// P1-05 (D4, D10): the owner's bell after an invitation is accepted, mark all read; the invitee's
// notification settings and sign-in history; a role change reaches the invitee's bell; the
// owner's company activity shows invite, accept and role change, and filters by event.
import { type Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  expectOneRowHeader,
  expectOverlay,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
  waitForMail,
} from './support'

/** On phones the bell sits in the header row, beside the menu button and the page title. */
async function expectBellInHeaderRow(page: Page): Promise<void> {
  const bell = await page.getByTestId('notification-bell').boundingBox()
  const menu = await page.getByTestId('menu-button').boundingBox()
  expect(bell && menu, 'bell and menu button are visible').toBeTruthy()
  const middle = (b: { y: number; height: number }) => b.y + b.height / 2
  expect(Math.abs(middle(bell!) - middle(menu!))).toBeLessThan(6)
  expect(bell!.x + bell!.width).toBeLessThanOrEqual((page.viewportSize()?.width ?? 375) + 0.5)
}

test('notifications, notification settings, sign-in history and company activity', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const checks = guard(page)
  const invitee = `notified-${project}-${run.id}@example.test`

  // The owner invites a member to Acme.
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  await page.goto('/members')
  const since = Date.now()
  await page.getByTestId('invite-open').click()
  await page.getByTestId('invite-email').fill(invitee)
  await page.getByTestId('invite-name').fill('Marta Gil')
  await page.getByTestId('invite-role').selectOption('member')
  await page.getByTestId('invite-submit').click()
  await expect(page.getByTestId(`invitation-${invitee}`)).toBeVisible()

  // The invitee accepts in a second browser.
  const mail = await waitForMail(invitee, since, (s) => /Acme Films/.test(s))
  const link = mail.text.match(
    /http:\/\/127\.0\.0\.1:\d+\/invitations\/accept\?token=[A-Za-z0-9_-]{43}/,
  )?.[0]
  expect(link, 'invitation link in the mail').toBeTruthy()
  const second = await secondPerson(browser, info)
  const theirs = await second.newPage()
  const theirChecks = guard(theirs)
  await theirs.goto(link!)
  // W6: a wrong code first; the failed attempt must appear in their sign-in history.
  const usedCode = await signInByCode(theirs, invitee, locale, { wrongFirst: true })
  await theirs.getByTestId('accept').click()
  await expect(theirs.getByTestId('home-company')).toContainText('Acme Films')

  // An invited account starts in the company's language (English here); in the Spanish runs the
  // invitee picks Español from the user menu, which saves it on the account.
  await openSidebar(theirs)
  if (es) {
    await theirs.getByTestId('user-menu').click()
    await theirs.getByRole('menuitem', { name: 'Español' }).click()
    await expect(theirs.getByTestId('nav-team')).toHaveText('Equipo')
  }

  // W6: the same code again after it was used (as after a sign-in that failed on the server). The
  // page never offers a used code back, so the request the page would send is sent directly;
  // asking for another code here would pass the per-IP code limit of the whole suite.
  const reused = await theirs.request.post('/api/v1/auth/login', {
    data: { email: invitee, code: usedCode },
  })
  expect(reused.status()).toBe(422)

  // A member sees no Activity link, and the page itself refuses (owners and admins only, P14).
  await expect(theirs.getByTestId('nav-team')).toBeVisible()
  await expect(theirs.getByTestId('nav-activity')).toHaveCount(0)
  await theirs.goto('/company/activity')
  await expect(theirs.getByTestId('activity-forbidden')).toBeVisible()

  // Their sign-in history shows the sign-in they just made (when, not where: C3).
  await theirs.goto('/account/sign-ins')
  await expect(theirs.getByTestId('sign-in-auth.signed_in').first()).toBeVisible()
  // Newest first: the used code, then the wrong code before the sign-in.
  const failed = theirs.getByTestId('sign-in-auth.sign_in_failed')
  await expect(failed).toHaveCount(2)
  await expect(failed.nth(0)).toContainText(es ? 'Código ya no válido' : 'Code no longer valid')
  await expect(failed.nth(1)).toContainText(es ? 'Código incorrecto' : 'Wrong code')
  await expectAccessible(theirs)
  await shot(theirs, info, '18-sign-ins')

  // Notification settings: email for role changes off, saved, still off after a reload.
  await theirs.goto('/settings/notifications')
  const roleEmail = theirs.getByTestId('preference-role_changed').getByTestId('pref-email')
  await expect(roleEmail).toBeChecked()
  await roleEmail.uncheck()
  await theirs.getByTestId('preferences-save').click()
  await expect(theirs.getByTestId('toast')).toBeVisible()
  if (project === 'phone') {
    await expectOneRowHeader(theirs)
    await expectBellInHeaderRow(theirs)
  }
  await expectAccessible(theirs)
  await shot(theirs, info, '19-notification-settings')
  await theirs.reload()
  await expect(
    theirs.getByTestId('preference-role_changed').getByTestId('pref-email'),
  ).not.toBeChecked()
  await expect(
    theirs.getByTestId('preference-role_changed').getByTestId('pref-in-app'),
  ).toBeChecked()

  // The owner's bell counts the acceptance (and the seed's "added to" notifications).
  await page.reload()
  const bell = page.getByTestId('notification-bell')
  await expect(page.getByTestId('notification-count')).toBeVisible()
  if (project === 'phone') await expectBellInHeaderRow(page)
  await bell.click()
  const panel = page.getByTestId('popover')
  await expectOverlay(page, panel, { name: 'notification panel', trigger: bell })
  await expect(panel.getByTestId('notification-invitation_accepted')).toContainText('Marta Gil')
  await expectAccessible(page)
  await shot(page, info, '20-notification-panel')
  await panel.getByTestId('notifications-read-all').click()
  await expect(page.getByTestId('notification-count')).toHaveCount(0)
  await page.keyboard.press('Escape')
  await expect(panel).toBeHidden()

  // The owner makes the invitee an admin; the invitee's bell shows it (in the app, not by email).
  await page.getByTestId(`member-${invitee}`).getByTestId('role-select').selectOption('admin')
  await expect(page.getByTestId(`member-${invitee}`).getByTestId('role-select')).toHaveValue(
    'admin',
  )
  await theirs.goto('/notifications')
  await expect(theirs.getByTestId('notification-count')).toBeVisible()
  await expect(theirs.getByTestId('notification-role_changed')).toBeVisible()
  await expectAccessible(theirs)
  await shot(theirs, info, '21-notifications')
  await theirs.getByTestId('notifications-page-read-all').click()
  await expect(theirs.getByTestId('notification-count')).toHaveCount(0)

  // The owner's company activity: invite, accept and role change, newest first; then a filter.
  await page.goto('/company/activity')
  const list = page.getByTestId('activity-list')
  await expect(list.getByTestId('activity-member.role_changed')).toBeVisible()
  await expect(list.getByTestId('activity-invitation.accepted')).toBeVisible()
  await expect(list.getByTestId('activity-invitation.created').first()).toBeVisible()
  const codes = await list
    .locator('li')
    .evaluateAll((rows) => rows.map((r) => r.getAttribute('data-test')))
  expect(codes.indexOf('activity-member.role_changed')).toBeLessThan(
    codes.indexOf('activity-invitation.accepted'),
  )
  await expectAccessible(page)
  await shot(page, info, '22-activity')
  await page.getByTestId('activity-event').selectOption('member.role_changed')
  await expect(list.getByTestId('activity-invitation.accepted')).toHaveCount(0)
  await expect(list.locator('li')).not.toHaveCount(0)
  for (const code of await list
    .locator('li')
    .evaluateAll((rows) => rows.map((r) => r.getAttribute('data-test'))))
    expect(code).toBe('activity-member.role_changed')
  await shot(page, info, '23-activity-filtered')

  await theirChecks.assertClean()
  await second.close()
  await checks.assertClean()
})
