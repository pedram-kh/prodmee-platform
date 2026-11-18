// P2-04: sales, share links and showcases. The owner adds a buyer and two pitches, moves one and
// filters; a member sees only the pitch of the project they are on. The owner shares a project:
// a signed-out browser sees the one-pager without stage, budget or notes, and no documents until
// "share documents" is on (then Pitch deck only, never Budget); a signed-in browser's requests to
// the public API carry no token and no X-Company, and the company list is never asked for (C3); a
// new link stops the old one. A showcase with two projects opens signed out, card by card.
// Desktop in English, phone in Spanish; every page checked with axe.
import type { Page, Request } from '@playwright/test'

import {
  expect,
  expectAccessible,
  expectOverlay,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
} from './support'

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
}

async function newProject(page: Page, title: string): Promise<string> {
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await expectOverlay(page, page.getByRole('dialog'), { name: 'new project dialog' })
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  return page.url()
}

// Toasts sit above dialogs (by design, so a dialog's own message is seen); on a phone the stack
// overlaps a dialog's bottom. Before checking that a dialog is on top, let earlier toasts close.
// Playwright's taps are mouse events: the pointer left where Save was (now under the toast) would
// count as a hover and pause it, which a real touch never does (P2-03 walk fix W3). Move it away.
async function noToasts(page: Page): Promise<void> {
  await page.mouse.move(1, 1)
  await expect(page.getByTestId('toast')).toHaveCount(0, { timeout: 10_000 })
}

const noHorizontalScroll = (page: Page) =>
  page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)

test('sales: a buyer and pitches, moved and filtered; a member sees only the pitches of their projects', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const { member } = run.people![project]!
  const checks = guard(page)
  const ours = `Pitched ${project} ${run.id}`
  const hidden = `Unseen ${project} ${run.id}`
  const buyer = `Netflix ${project} ${run.id}`

  await intoAcme(page, es)
  const oursUrl = await newProject(page, ours)
  await newProject(page, hidden)
  // The member goes on the first project only.
  await page.goto(oursUrl)
  const people = page.getByTestId('project-people')
  await people.getByTestId('people-choice').selectOption({ label: member.name })
  await people.getByTestId('people-add-submit').click()
  await expect(page.getByTestId('toast').filter({ hasText: member.name })).toBeVisible()

  // A buyer, then a pitch for each project.
  await page.goto('/sales')
  await page.getByRole('tab', { name: es ? 'Compradores' : 'Buyers' }).click()
  await noToasts(page)
  await page.getByTestId('new-buyer').click()
  await expectOverlay(page, page.getByRole('dialog'), { name: 'buyer dialog' })
  await page.getByTestId('buyer-platform').fill(buyer)
  await page.getByTestId('buyer-save').click()
  await expect(page.getByTestId('buyers-list')).toContainText(buyer)
  await expectAccessible(page)
  await page.getByRole('tab', { name: es ? 'Embudo' : 'Pipeline' }).click()
  for (const title of [ours, hidden]) {
    await noToasts(page)
    await page.getByTestId('new-pitch').click()
    const dialog = page.getByRole('dialog')
    await expectOverlay(page, dialog, { name: 'pitch dialog' })
    await dialog.getByTestId('pitch-project').selectOption({ label: title })
    await dialog.getByTestId('pitch-buyer').selectOption({ label: buyer })
    await dialog.getByTestId('pitch-save').click()
    await expect(dialog).toBeHidden()
  }
  const card = (title: string) => page.locator('[data-pitch]', { hasText: title })
  await expect(
    page.getByTestId('sales-col-preparing').locator('[data-pitch]', { hasText: ours }),
  ).toBeVisible()

  // Move: drag on desktop, the status menu on a phone (and for keyboards).
  if (info.project.name === 'desktop') {
    await card(ours).dragTo(page.getByTestId('sales-col-sent'))
  } else {
    await card(ours).getByTestId('pitch-status').selectOption({ label: 'Enviado' })
  }
  await expect(
    page.getByTestId('sales-col-sent').locator('[data-pitch]', { hasText: ours }),
  ).toBeVisible()
  await page.getByTestId('sales-filter-project').selectOption({ label: hidden })
  await expect(card(ours)).toHaveCount(0)
  await expect(card(hidden)).toBeVisible()
  await page.getByTestId('sales-filter-project').selectOption({ index: 0 })
  await expectAccessible(page)
  expect(await noHorizontalScroll(page)).toBe(true)
  await shot(page, info, '60-sales-pipeline')
  await checks.assertClean()

  // The member: only the pitch of the project they are on.
  const memberContext = await secondPerson(browser, info)
  const mine = await memberContext.newPage()
  const memberChecks = guard(mine)
  await mine.goto('/')
  await signInByCode(mine, member.email, locale)
  await expect(mine.getByTestId('greeting')).toBeVisible()
  await mine.goto('/sales')
  await expect(mine.locator('[data-pitch]', { hasText: ours })).toBeVisible()
  await expect(mine.locator('[data-pitch]', { hasText: hidden })).toHaveCount(0)
  await expectAccessible(mine)
  await memberChecks.assertClean()
  await memberContext.close()
})

test('share: the client sees the one-pager signed out and signed in, documents only when shared; a new link stops the old; a showcase', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const checks = guard(page)
  const title = `Client share ${project} ${run.id}`
  const second = `Second ${project} ${run.id}`

  await intoAcme(page, es)
  const url = await newProject(page, title)
  await page.getByTestId('project-edit').click()
  await page.getByTestId('edit-tagline').fill('A coast that keeps its secrets.')
  await page.getByTestId('edit-notes').fill(`Internal note ${run.id}`)
  await page.getByTestId('edit-save').click()
  await expect(page).toHaveURL(url)
  // A deck in Pitch deck, a budget in Budget.
  const docs = page.getByTestId('project-documents')
  await expect(docs.getByTestId('documents-client-pitch_deck')).toBeVisible()
  await expect(docs.getByTestId('documents-client-budget')).toHaveCount(0)
  await docs.getByTestId('documents-upload-pitch_deck').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(
    docs
      .getByTestId('documents-pitch_deck')
      .locator('li[data-test^="document-"]')
      .getByTestId('document-open'),
  ).toBeVisible({ timeout: 30_000 })
  await docs.getByTestId('documents-upload-budget').setInputFiles({
    name: 'budget.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from('item,amount\nCast,120000\n'),
  })
  await expect(
    docs
      .getByTestId('documents-budget')
      .locator('li[data-test^="document-"]')
      .getByTestId('document-download'),
  ).toBeVisible({ timeout: 30_000 })

  // Share: the dialog says what the client sees; documents are off.
  await noToasts(page)
  await page.getByTestId('project-share').click()
  const dialog = page.getByRole('dialog')
  await expectOverlay(page, dialog, { name: 'share dialog' })
  // The share dialog's controls by their test ids: a confirm may stack a second dialog on it.
  const toggle = page.getByTestId('share-documents').getByRole('switch')
  await expect(page.getByTestId('share-sees')).toBeVisible()
  await page.getByTestId('share-create').click()
  const preview = page.getByTestId('share-preview')
  await expect(preview).toBeVisible()
  await expect(toggle).toHaveAttribute('aria-checked', 'false')
  await expectAccessible(page)
  await shot(page, info, '61-share-dialog')
  const link = (await preview.getAttribute('href'))!
  const path = new URL(link).pathname

  // Signed out: the one-pager, no stage, budget, notes or documents.
  const outContext = await secondPerson(browser, info)
  const client = await outContext.newPage()
  const clientChecks = guard(client)
  await client.goto(path)
  await expect(client.getByTestId('public-one-pager')).toContainText(title)
  await expect(client.getByTestId('public-one-pager')).toContainText(
    'A coast that keeps its secrets.',
  )
  await expect(client.getByTestId('public-company')).toContainText('Acme Films')
  await expect(client.locator('body')).not.toContainText(`Internal note ${run.id}`)
  await expect(client.getByTestId('project-internal')).toHaveCount(0)
  await expect(client.getByTestId('public-documents')).toHaveCount(0)
  expect(await client.locator('meta[name="robots"]').getAttribute('content')).toBe(
    'noindex, nofollow',
  )
  await expectAccessible(client)
  expect(await noHorizontalScroll(client)).toBe(true)
  await shot(client, info, '62-share-client')

  // Documents on: the deck, never the budget.
  await toggle.click()
  await expect(toggle).toHaveAttribute('aria-checked', 'true')
  await client.reload()
  const listed = client.getByTestId('public-documents')
  await expect(listed).toContainText('one-pager.pdf')
  await expect(listed).not.toContainText('budget.csv')
  const download = client.waitForEvent('download')
  await listed.getByTestId('public-document-download').first().click()
  expect((await download).suggestedFilename()).toBe('one-pager.pdf')

  // Signed in (the owner's own browser): no token, no X-Company, no company list (C3).
  const publicRequests: Request[] = []
  let companyList = 0
  const watch = (r: Request) => {
    if (r.url().includes('/api/v1/public/')) publicRequests.push(r)
    if (r.url().endsWith('/api/v1/me/companies')) companyList++
  }
  const own = await page.context().newPage()
  own.on('request', watch)
  await own.goto(path)
  await expect(own.getByTestId('public-one-pager')).toContainText(title)
  expect(publicRequests.length).toBeGreaterThan(0)
  for (const r of publicRequests) {
    const headers = await r.allHeaders()
    expect(headers.authorization, r.url()).toBeUndefined()
    expect(headers['x-company'], r.url()).toBeUndefined()
  }
  expect(companyList).toBe(0)
  await own.close()

  // A new link: the old one says "no longer available" at once.
  await page.getByTestId('share-regenerate').click()
  await page.getByTestId('confirm-ok').click()
  await expect(preview).not.toHaveAttribute('href', link)
  await client.goto(path)
  await expect(client.getByTestId('public-unavailable')).toBeVisible()
  await expectAccessible(client)
  await shot(client, info, '63-share-unavailable')
  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()

  // A showcase with two projects, opened signed out.
  await newProject(page, second)
  await page.goto('/sales')
  await page.getByRole('tab', { name: 'Showcases' }).click()
  await noToasts(page)
  await page.getByTestId('new-showcase').click()
  const form = page.getByRole('dialog')
  await expectOverlay(page, form, { name: 'showcase dialog' })
  await form.getByTestId('showcase-title').fill(`Slate ${run.id}`)
  await form.getByTestId('showcase-projects').getByLabel(title).check()
  await form.getByTestId('showcase-projects').getByLabel(second).check()
  await form.getByTestId('showcase-save').click()
  await expect(form).toBeHidden()
  const item = page.locator('[data-showcase]', { hasText: `Slate ${run.id}` })
  await expect(item).toContainText(`${title} · ${second}`)
  await expectAccessible(page)
  const showcasePath = new URL((await item.getByTestId('showcase-preview').getAttribute('href'))!)
    .pathname
  await client.goto(showcasePath)
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(2)
  await expectAccessible(client)
  expect(await noHorizontalScroll(client)).toBe(true)
  await shot(client, info, '64-showcase-client')
  await client.locator('[data-test^="public-card-"]', { hasText: second }).click()
  await expect(client.getByTestId('public-one-pager')).toContainText(second)
  await client.getByTestId('public-back').click()
  await expect(client.getByTestId('public-showcase-projects')).toBeVisible()
  await clientChecks.assertClean()
  await outContext.close()
  await checks.assertClean()
})
