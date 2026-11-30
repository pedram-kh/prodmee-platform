// D10: invite a member and accept as them in a second browser; change a role (C2: to owner asks
// first); disable them and their next page loses the company (tests 28, 30, 31, 32).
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

test('invite, accept in a second browser, change a role, disable', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const checks = guard(page)
  const invitee = `invitee-${project}-${run.id}@example.test`

  // The owner, signed in by the setup project, lands home with Acme selected (two companies).
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  await page.goto('/members')
  // P8 (F1): the header names the page, "Team"; the company is in the sidebar.
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(es ? 'Equipo' : 'Team')
  if (project === 'phone') await expectOneRowHeader(page)
  await expectAccessible(page)
  await shot(page, info, '04-team')

  // CH-007 F8: an owner adds themself to the greenlight committee and removes themself; the run
  // may already have seated them (the greenlight e2e), so the test starts from either state and
  // leaves it as it found it.
  const addMe = page.getByTestId('committee-add').filter({
    hasText: es ? 'Añadirme al comité' : 'Add me to the committee',
  })
  const removeMe = page.getByTestId('committee-remove').filter({
    hasText: es ? 'Quitarme del comité' : 'Remove me from the committee',
  })
  await expect(addMe.or(removeMe)).toHaveCount(1)
  const seatedAtFirst = (await removeMe.count()) === 1
  const toggle = async (on: boolean) => {
    await (on ? addMe : removeMe).click()
    await expect(page.getByTestId('toast').last()).toContainText(
      on
        ? es
          ? 'Estás en el comité de luz verde.'
          : 'You are on the greenlight committee.'
        : es
          ? 'Ya no estás en el comité de luz verde.'
          : 'You are no longer on the greenlight committee.',
    )
    await expect(on ? removeMe : addMe).toHaveCount(1)
  }
  await toggle(!seatedAtFirst)
  await expectAccessible(page)
  await shot(page, info, 'ch7-team-committee-me')
  await toggle(seatedAtFirst)
  // Let the two toasts go before the steps that read the next one.
  await expect(page.getByTestId('toast')).toHaveCount(0, { timeout: 15_000 })

  // Invite as Member from the dialog.
  const since = Date.now()
  // Escape closes the dialog in a real browser (D7; BR5), then it opens again.
  await page.getByTestId('invite-open').click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toBeHidden()
  await expect(page.getByTestId('invite-open')).toBeFocused()
  await page.getByTestId('invite-open').click()
  await page.getByTestId('invite-email').fill(invitee)
  await page.getByTestId('invite-name').fill('Lucía Pérez')
  await page.getByTestId('invite-role').selectOption('member')
  // F6: the dialog is opaque and above the page it covers.
  await expectOverlay(page, page.getByRole('dialog'), {
    name: 'invite dialog',
    covers: [page.locator('main')], // behind a modal the page is aria-hidden
  })
  await expectAccessible(page)
  await shot(page, info, '05-invite-dialog')
  await page.getByTestId('invite-submit').click()
  await expect(page.getByTestId('toast')).toContainText(invitee)
  await expectOverlay(page, page.getByTestId('toast'), { name: 'toast' })
  await expect(page.getByTestId(`invitation-${invitee}`)).toBeVisible()
  await shot(page, info, '06-invited')

  // The invitee opens the link in a second browser, signs in by code and accepts.
  const mail = await waitForMail(invitee, since, (s) => /Acme Films/.test(s))
  const link = mail.text.match(
    /http:\/\/127\.0\.0\.1:\d+\/invitations\/accept\?token=[A-Za-z0-9_-]{43}/,
  )?.[0]
  expect(link, 'invitation link in the mail').toBeTruthy()
  const second = await secondPerson(browser, info)
  const theirs = await second.newPage()
  const theirChecks = guard(theirs)
  await theirs.goto(link!)
  await expect(theirs).toHaveURL(/\/login\?redirect=/)
  await signInByCode(theirs, invitee, locale)
  await expect(theirs).toHaveURL(/\/invitations\/accept$/) // the token left the address bar
  await expect(theirs.getByTestId('offer')).toContainText('Acme Films')
  await expectAccessible(theirs)
  await shot(theirs, info, '07-accept')
  await theirs.getByTestId('accept').click()
  await expect(theirs.getByTestId('home-company')).toContainText('Acme Films')
  await shot(theirs, info, '08-invitee-home')

  // Owner: a role change to owner asks first (C2); cancelling changes nothing.
  await page.reload()
  const row = page.getByTestId(`member-${invitee}`)

  // P1-04: each name opens a mini card (P14 = A), drawn on its own surface above the table.
  const openCard = row.getByTestId('member-card-open')
  await openCard.click()
  const card = page.getByTestId('popover')
  await expectOverlay(page, card, { name: 'member card', trigger: openCard })
  await expect(card.getByTestId('member-card')).toContainText('Lucía Pérez')
  await expectAccessible(page)
  await shot(page, info, '17-member-card')
  await card.getByTestId('member-card-view').click()
  await expect(page).toHaveURL(/\/team\/[0-9a-f-]{36}$/)
  await expect(page.getByTestId('profile-name')).toHaveText('Lucía Pérez')
  await page.goBack()
  await expect(row.getByTestId('role-select')).toBeVisible()
  await row.getByTestId('role-select').selectOption('owner')
  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText(
    es ? '¿Hacer propietario a Lucía Pérez?' : 'Make Lucía Pérez an owner?',
  )
  await expectOverlay(page, dialog, { name: 'confirm dialog' })
  await expectAccessible(page)
  await shot(page, info, '09-confirm-owner')
  await page.getByTestId('confirm-cancel').click()
  await expect(dialog).toBeHidden()
  await expect(row.getByTestId('role-select')).toHaveValue('member')

  // Other role changes are direct.
  await row.getByTestId('role-select').selectOption('admin')
  await expect(row.getByTestId('role-select')).toHaveValue('admin')
  await expect(page.getByRole('dialog')).toBeHidden()

  // Disable (confirmed); the invitee's next page loses the company.
  await row.getByTestId('disable').click()
  // F4: the confirmation opens with Cancel focused.
  await expect(page.getByTestId('confirm-cancel')).toBeFocused()
  await page.getByTestId('confirm-ok').click()
  await expect(row.getByTestId('enable')).toBeVisible()
  // F3: no role or disable control on your own row. CH-007 F8: an owner's own row has the
  // committee button only.
  const own = page.getByTestId(`member-${run.owners[project]!.email}`)
  await expect(own.getByTestId('disable')).toHaveCount(0)
  await expect(
    own.getByTestId('committee-add').or(own.getByTestId('committee-remove')),
  ).toHaveCount(1)
  await shot(page, info, '10-disabled')

  await theirs.goto('/')
  await expect(theirs.getByTestId('company-lost')).toBeVisible()
  await expect(theirs.getByTestId('no-company')).toBeVisible()
  await expectAccessible(theirs)
  await shot(theirs, info, '11-lost-access')

  await theirChecks.assertClean()
  await second.close()
  await checks.assertClean()
})
