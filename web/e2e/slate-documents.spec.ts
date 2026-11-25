// P2-03 (D2–D11, D17): a project's documents. The owner uploads a PDF into Scripts, an image into
// Files and a CSV into Budget; opens the PDF through a short-lived link; discusses it with Sícala
// (the scripted model); runs auto-fill (only the empty tagline is filled); sets a cover, which the
// board's card shows within its geometry. The external on the project sees every collection but
// Budget. Desktop in English, phone in Spanish; every page checked with axe.
import type { Page } from '@playwright/test'

import {
  FIXTURES,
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

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname

async function newProject(page: Page, title: string): Promise<string> {
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await expectOverlay(page, page.getByRole('dialog'), { name: 'new project dialog' })
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  return page.url()
}

test('documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const { external } = run.people![project]!
  const checks = guard(page)
  const title = `Docs ${project} ${run.id}`

  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  const url = await newProject(page, title)

  // Upload a PDF into Scripts, an image into Files and a CSV into Budget.
  await openTab(page, 'documents')
  const docs = page.getByTestId('project-documents')
  await docs.getByTestId('documents-upload-scripts').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  const script = docs
    .getByTestId('documents-scripts')
    .locator('li[data-test^="document-"]', { hasText: 'one-pager.pdf' })
  await expect(script.getByTestId('document-open')).toBeVisible({ timeout: 30_000 })
  await docs.getByTestId('documents-upload-general').setInputFiles(`${FIXTURES}logo.png`)
  await expect(
    docs
      .getByTestId('documents-general')
      .locator('li[data-test^="document-"]', { hasText: 'logo.png' })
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
      .locator('li[data-test^="document-"]', { hasText: 'budget.csv' })
      .getByTestId('document-download'),
  ).toBeVisible({ timeout: 30_000 })
  await expect(script).toContainText(es ? '2 páginas' : '2 pages')
  await expectAccessible(page)
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)
  await shot(page, info, '60-documents')

  // Open the PDF: a fresh link from the API, valid 60 seconds, served as a PDF.
  const linkPromise = page.waitForResponse((r) => /\/documents\/[0-9a-f-]+\/url/.test(r.url()))
  const popupPromise = page.waitForEvent('popup')
  await script.getByTestId('document-open').click()
  const link = ((await (await linkPromise).json()) as { data: { url: string } }).data.url
  expect(link).toContain('X-Amz-Expires=60')
  expect(link).toContain('response-content-type=application%2Fpdf')
  expect(link).toContain('response-content-disposition=inline')
  await (await popupPromise).close()

  // Discuss the PDF with Sícala: the panel opens with it attached; the reply comes from it.
  await script.getByTestId('document-discuss').click()
  const sicala = page.getByTestId('sicala-panel')
  await expect(sicala.getByTestId('sicala-attached')).toContainText('one-pager.pdf')
  await sicala
    .getByTestId('sicala-input')
    .fill(es ? 'Resume este documento' : 'Summarise this document')
  // W3: on the phone the toast stack sits above the open panel's composer, and a tap on a toast
  // does not hold it up (before W3 it did, until the next tap elsewhere). A mouse hover still pauses
  // the toasts until the pointer leaves; Playwright's clicks are mouse events, and a full-page
  // review screenshot can fire the enter and never the leave (review O1), so the pointer first
  // passes over the stack and off it.
  const toasts = page.getByTestId('toast')
  if ((await toasts.count()) > 0) {
    await toasts.first().hover()
    await page.mouse.move(10, 10)
  }
  if (info.project.name === 'phone') {
    const stack = await page.locator('.pm-toaster').boundingBox()
    const composer = await sicala.locator('form.sicala-panel__input').boundingBox()
    expect(stack && composer && stack.y + stack.height <= composer.y + 1).toBe(true)
    if ((await toasts.count()) > 0) await toasts.first().locator('.pm-toast__message').tap()
  }
  await expect(page.getByTestId('toast')).toHaveCount(0, { timeout: 15_000 })
  await sicala.getByTestId('sicala-send').click()
  await expect(sicala.getByTestId('sicala-reply').last()).toContainText('two-page one-pager', {
    timeout: 15_000,
  })
  await expect(sicala.getByTestId('sicala-user-documents').last()).toContainText('one-pager.pdf')
  await expect(sicala.getByTestId('sicala-attached')).toHaveCount(0)
  await expectAccessible(page)
  await shot(page, info, '61-sicala-document')
  await page.keyboard.press('Escape')

  // Auto-fill fills only the empty tagline; then a cover.
  await page.goto(`${url}/edit`)
  await page
    .getByTestId('edit-logline')
    .fill(es ? 'Una fiscal tira de un hilo.' : 'A prosecutor pulls one thread.')
  await page.getByTestId('autofill-run').click()
  await expect(page.getByTestId('autofill-done')).toBeVisible({ timeout: 30_000 })
  await expect(page.getByTestId('edit-tagline')).toHaveValue(
    'One prosecutor, one thread, one border.',
  )
  // X1: the suggested field carries the tag (read by screen readers); the person's own does not.
  await expect(
    page
      .locator('.pm-field', { has: page.getByTestId('edit-tagline') })
      .getByTestId('field-suggested'),
  ).toHaveText(es ? 'Sugerido por Sícala' : 'Suggested by Sícala')
  await expect(
    page
      .locator('.pm-field', { has: page.getByTestId('edit-logline') })
      .getByTestId('field-suggested'),
  ).toHaveCount(0)
  await expect(page.getByTestId('edit-logline')).toHaveValue(
    es ? 'Una fiscal tira de un hilo.' : 'A prosecutor pulls one thread.',
  )
  await page
    .getByTestId('cover-edit')
    .getByTestId('image-input')
    .setInputFiles(`${FIXTURES}photo-exif.jpg`)
  await expect(page.getByTestId('cover-edit').getByTestId('logo-preview')).toBeVisible({
    timeout: 30_000,
  })
  await expectAccessible(page)
  await shot(page, info, '62-edit-autofill-cover')
  await page.getByTestId('edit-save').click()
  await expect(page.getByTestId('one-pager')).toContainText(
    'One prosecutor, one thread, one border.',
  )
  await expect(page.getByTestId('project-hero')).toHaveClass(/sheet__hero--cover/)

  // The board's card shows the cover within its geometry (G3's check, wider font included).
  await page.goto('/slate')
  const card = page.locator('[data-project]', { hasText: title })
  await expect(card.getByTestId('card-cover')).toBeVisible()
  // W2: the cover fades into the card body at its lower edge (a mask), not a hard cut.
  expect(
    await card
      .getByTestId('card-cover')
      .evaluate((img) => getComputedStyle(img).maskImage || getComputedStyle(img).webkitMaskImage),
  ).toMatch(/^linear-gradient\(/)
  await expectCardFits(page, title, `${project} cover`)
  await shot(page, info, '63-card-cover')

  // The external, put on the project: every collection but Budget.
  await page.goto(url)
  await openTab(page, 'people')
  const people = page.getByTestId('project-people')
  await people
    .getByTestId('people-choice')
    .selectOption({ label: `${external.name} · ${es ? 'Externo' : 'External'}` })
  await people.getByTestId('people-add-submit').click()
  await expect(people).toContainText(external.name)

  // The external opens the project's link in a fresh browser, signs in and is sent on to it, with
  // no company stored yet (the CI failure at 4df9f1b: the page's requests went out with no
  // X-Company; the guard now chooses the company first).
  const externalContext = await secondPerson(browser, info)
  const theirs = await externalContext.newPage()
  const theirChecks = guard(theirs)
  await theirs.goto(url)
  await signInByCode(theirs, external.email, locale)
  await expect(theirs).toHaveURL(url)
  await openTab(theirs, 'documents')
  const theirDocs = theirs.getByTestId('project-documents')
  await expect(theirDocs.getByTestId('documents-scripts')).toContainText('one-pager.pdf')
  await expect(theirDocs.getByTestId('documents-budget')).toHaveCount(0)
  await expect(theirDocs.getByTestId('documents-upload-scripts')).toHaveCount(0)
  await expectAccessible(theirs)
  await shot(theirs, info, '64-external-documents')
  await theirChecks.assertClean()
  await externalContext.close()
  await checks.assertClean()
})
