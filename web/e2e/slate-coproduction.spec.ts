// P2-02 half 2 (D7–D12, C9, C11): a co-production between Acme Films and Gamma Pictures, whose owner
// has no membership in Acme. Gamma's owner makes the partner code; Acme's owner invites with it
// (edit); Gamma's owner sees exactly the C9 fields, accepts, finds the project on Gamma's board with
// "Coprod" and Acme's name, edits it, and cannot see Acme's other project; Acme narrows the access to
// read and Gamma can no longer edit; Gamma leaves. Desktop in English, phone in Spanish. Every
// overlay opened is checked with expectOverlay.
import type { Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  expectCardFits,
  expectOverlay,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
  openTab,
} from './support'

const cardIn = (page: Page, title: string) => page.locator('[data-project]', { hasText: title })

async function newProject(page: Page, title: string): Promise<string> {
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await expectOverlay(page, page.getByRole('dialog'), { name: 'new project dialog' })
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  return page.url()
}

test('co-production: a partner with no Acme membership is invited by code, accepts, edits, is narrowed to read, and leaves', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const gala = run.partners![project]!
  const checks = guard(page)
  const shared = `Copro ${project} ${run.id}`
  const hidden = `Acme only ${project} ${run.id}`

  // Gamma's owner signs in (no membership in Acme) and makes the partner code.
  const gammaContext = await secondPerson(browser, info)
  const theirs = await gammaContext.newPage()
  const theirChecks = guard(theirs)
  await theirs.goto('/')
  await signInByCode(theirs, gala.email, locale)
  await expect(theirs.getByTestId('greeting')).toBeVisible()
  await theirs.goto('/company/settings')
  await theirs.getByTestId('partner-code-rotate').click()
  const code = (await theirs.getByTestId('partner-code-value').textContent())?.trim() ?? ''
  expect(code).toMatch(/^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$/)
  await expectAccessible(theirs)
  await shot(theirs, info, '50-partner-code')

  // Acme's owner creates two projects and invites Gamma to one of them, with edit.
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  const hiddenUrl = await newProject(page, hidden)
  const sharedUrl = await newProject(page, shared)
  await openTab(page, 'people')
  const partners = page.getByTestId('project-partners')
  await partners.getByTestId('partner-invite-code').fill('ZZZZ-ZZZZ-ZZZZ')
  await partners.getByTestId('partner-invite-submit').click()
  await expect(partners).toContainText(
    es ? 'Ninguna empresa tiene este código' : 'No company has this code',
  )
  await partners.getByTestId('partner-invite-code').fill(code)
  await partners.getByTestId('partner-invite-access').selectOption('edit')
  await partners.getByTestId('partner-invite-submit').click()
  await expect(partners.getByTestId('partnership-status')).toHaveText(es ? 'Pendiente' : 'Pending')
  await expect(partners).toContainText(es ? 'Invitación pendiente' : 'Invitation pending')
  await expect(partners).not.toContainText('Gamma Pictures')
  await expectAccessible(page)
  await shot(page, info, '51-partners-invited')

  // P2-02 half 2 walk: a request that fails (here the partner list, cut off) is handled on the
  // page, with its notice; guard() fails the test on an "Unhandled error" or an uncaught one.
  await page.route('**/api/v1/projects/*/partners', (r) => r.abort('failed'))
  await page.reload()
  await expect(partners).toContainText(
    es
      ? 'No se pudieron cargar las empresas socias.'
      : 'The partner companies could not be loaded.',
  )
  await page.unroute('**/api/v1/projects/*/partners')
  await page.reload()
  await expect(partners.getByTestId('partnership-status')).toHaveText(es ? 'Pendiente' : 'Pending')

  // Gamma's owner sees exactly the C9 fields, accepts, and finds the project on Gamma's board.
  await theirs.goto('/slate')
  const invitation = theirs.getByTestId('partner-invitations')
  await expect(invitation).toContainText('Acme Films')
  await expect(invitation).toContainText(shared)
  await expect(invitation).toContainText(run.owners[project]!.name)
  await expectAccessible(theirs)
  await shot(theirs, info, '52-partner-invitation')
  await invitation.getByTestId('partner-invitation-accept').click()
  await expect(theirs.getByTestId('partner-invitations')).toHaveCount(0)
  const card = cardIn(theirs, shared)
  await expect(card.getByTestId('card-coprod')).toBeVisible()
  await expect(card.getByTestId('card-owner')).toHaveText('Acme Films')
  // CH-011 X9: the partner icon is the owner company's view only; the partner sees the owner's name.
  await expect(card.getByTestId('partners-mark')).toHaveCount(0)
  await expect(cardIn(theirs, hidden)).toHaveCount(0)
  await expectCardFits(theirs, shared, `${project} partner`)
  await shot(theirs, info, '53-partner-board')

  // Gamma edits the shared project (edit access) and cannot open Acme's other project.
  await theirs.goto(sharedUrl)
  await openTab(theirs, 'people')
  await expect(theirs.getByTestId('shared-project')).toContainText(
    es ? 'Compartido por Acme Films · puedes editarlo' : 'Shared by Acme Films · you can edit it',
  )
  await openTab(theirs, 'overview')
  await expect(theirs.getByTestId('project-coline')).toHaveText('Acme Films × Gamma Pictures')
  await theirs.getByTestId('project-edit').click()
  await expect(theirs.getByTestId('edit-notes')).toHaveCount(0)
  await expect(theirs.getByTestId('edit-origin')).toHaveCount(0)
  await theirs.getByTestId('edit-logline').fill(es ? 'Una coproducción.' : 'A co-production.')
  await theirs.getByTestId('edit-save').click()
  await expect(theirs.getByTestId('one-pager')).toContainText(
    es ? 'Una coproducción.' : 'A co-production.',
  )
  await expectAccessible(theirs)
  expect(
    await theirs.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)
  await shot(theirs, info, '54-partner-project')
  await theirs.goto(hiddenUrl)
  await expect(theirs.getByTestId('project-missing')).toBeVisible()

  // Acme sees Gamma by name now, and narrows it to read.
  await page.reload()
  await expect(partners).toContainText('Gamma Pictures')
  await partners.getByTestId('partnership-access').selectOption('read')
  await expect(partners.getByTestId('partnership-access')).toHaveValue('read')
  await openTab(page, 'overview')
  await expect(page.getByTestId('one-pager')).toContainText(
    es ? 'Una coproducción.' : 'A co-production.',
  )
  // P3 walk F1: the owner's header shows "Coprod" as a chip sized to its word, not the card's width.
  const coprod = page.getByTestId('project-coprod')
  await expect(coprod).toBeVisible()
  const chip = (await coprod.boundingBox())!
  const header = (await page.getByTestId('project-header').boundingBox())!
  expect(chip.width).toBeLessThan(header.width * 0.4)
  // CH-011 X9: on Acme's board and list the card and the row carry the partner icon, named by the
  // partner; the production-type tag stays the type ("Coprod" after the invitation set it).
  const named = es ? 'Coproducido con Gamma Pictures' : 'Co-produced with Gamma Pictures'
  await page.goto('/slate')
  const ours = cardIn(page, shared)
  await expect(ours.getByTestId('partners-mark')).toHaveAttribute('title', named)
  await expect(ours.getByRole('img', { name: named })).toBeVisible()
  await expect(ours.getByTestId('card-coprod')).toBeVisible()
  await expectCardFits(page, shared, `${project} owner with partner`)
  await shot(page, info, 'ch11-card-partners')
  await page.goto('/projects')
  const row = page.locator('tr', { hasText: shared })
  await expect(row.getByTestId('partners-mark')).toHaveAttribute('aria-label', named)
  await expectAccessible(page)
  await shot(page, info, 'ch11-list-partners')
  await page.goto(sharedUrl)

  // Gamma can no longer edit; it leaves (confirmed first) and the project leaves its board.
  await theirs.goto(sharedUrl)
  await openTab(theirs, 'people')
  await expect(theirs.getByTestId('shared-project')).toContainText(
    es ? 'puedes leerlo' : 'you can read it',
  )
  await expect(theirs.getByTestId('project-edit')).toHaveCount(0)
  await theirs.getByTestId('partnership-leave').click()
  const confirmLeave = theirs.getByRole('alertdialog').or(theirs.getByRole('dialog'))
  await expectOverlay(theirs, confirmLeave, { name: 'leave co-production confirm' })
  await theirs.getByTestId('confirm-ok').click()
  await expect(theirs).toHaveURL(/\/slate$/)
  await expect(cardIn(theirs, shared)).toHaveCount(0)

  await page.reload()
  await openTab(page, 'people')
  await expect(partners.getByTestId('partnership-status')).toHaveText(es ? 'Terminada' : 'Ended')
  await theirChecks.assertClean()
  await gammaContext.close()
  await checks.assertClean()
})
