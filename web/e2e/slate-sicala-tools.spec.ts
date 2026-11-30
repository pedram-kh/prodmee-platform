// P2-06 (C-S8): Sícala's Slate tools and whole-document reading, against the scripted model. The
// owner asks Sícala to fill a one-pager (one card, several fields, confirmed), to put a member on two
// projects (one card), to open a project's budget (a button), and drops a file into the conversation
// and has it filed; a long text PDF shows the cost note before it is read; a cover is set from a PDF
// page; a scanned PDF is transcribed after its cost is shown. Desktop in English; the phone checks the
// card and the button at 375 px in Spanish. Axe and the CSP guard on every screen.
//
// Named to run after sicala.spec.ts, slate-documents.spec.ts and slate-people.spec.ts (the suite runs
// files in name order, one worker): its messages count against the owner's 10 Sícala messages a
// minute (P1-06, a product limit), and putting the seeded member on two projects notifies them, so
// running first made those specs meet the limit and extra notifications (P2-06 board at 6dd3297).
import type { Locator, Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  guard,
  openSidebar,
  readRun,
  shot,
  shotOf,
  test,
  openTab,
} from './support'

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname

async function api(
  page: Page,
  method: string,
  path: string,
  body?: unknown,
): Promise<{ status: number; data: unknown }> {
  return page.evaluate(
    async ({ method, path, body }) => {
      const response = await fetch(`/api/v1${path}`, {
        method,
        headers: {
          Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
          'X-Company': localStorage.getItem('prodmee.company') ?? '',
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      })
      const text = await response.text()
      return { status: response.status, data: text ? JSON.parse(text) : null }
    },
    { method, path, body },
  )
}

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
}

async function newProject(page: Page, title: string): Promise<string> {
  const created = await api(page, 'POST', '/projects', { title, format: { code: 'film' } })
  expect(created.status).toBe(201)
  return (created.data as { data: { id: string } }).data.id
}

/** Opens the panel and returns it with a send() that waits until Sícala can be written to again. */
async function openPanel(page: Page) {
  if (await page.getByTestId('menu-button').isVisible()) await page.keyboard.press('Escape')
  const panel = page.getByTestId('sicala-panel')
  if (!(await panel.isVisible())) await page.getByTestId('sicala-launcher').click()
  await expect(panel).toBeVisible()
  const input = panel.getByTestId('sicala-input')
  // The owner's 10 Sícala messages a minute (P1-06) are shared with the other Sícala specs of the
  // same project's run; a 429 is the product's limit working, so the message waits out the minute
  // and is sent again (P2-06 board at adfd050: the phone run met the limit after its earlier specs).
  const send = async (text: string) => {
    for (let attempt = 0; attempt < 2; attempt++) {
      await input.fill(text)
      await expect(panel.getByTestId('sicala-send')).toBeEnabled()
      const posted = page.waitForResponse(
        (r) =>
          r.request().method() === 'POST' &&
          /\/sicala\/conversations\/[^/]+\/messages$/.test(new URL(r.url()).pathname),
      )
      await input.press('Enter')
      if ((await posted).status() !== 429) return
      await page.waitForTimeout(61_000)
    }
    throw new Error('Sícala refused the message twice (429)')
  }
  return { panel, send }
}

async function confirmCard(card: Locator, es: boolean): Promise<void> {
  await card.getByTestId('proposal-confirm').click()
  await expect(card.getByTestId('proposal-outcome')).toHaveText(es ? 'Hecho' : 'Done')
}

test('Sícala proposes, the person confirms: a one-pager, people on two projects, a page to open', async ({
  page,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  await intoAcme(page, es)
  const faro = await newProject(page, `Faro ${info.project.name} ${run.id}`)
  const costa = await newProject(page, `Costa ${info.project.name} ${run.id}`)
  const members = await api(page, 'GET', '/company/members?limit=100')
  const member = (members.data as { data: { id: string; user: { email: string } }[] }).data.find(
    (m) => m.user.email === run.people![info.project.name]!.member.email,
  )!

  const { panel, send } = await openPanel(page)

  // One card, several fields, each old → new; nothing changes until Confirm.
  await send(`Fill in the one-pager of ${faro}`)
  const fill = panel.getByTestId('proposal-update_project').last()
  await expect(fill.getByTestId('proposal-logline')).toHaveText(
    '— → A lighthouse keeper refuses to leave.',
  )
  await expect(fill.getByTestId('proposal-tagline')).toHaveText('— → The light stays on.')
  await expectAccessible(page)
  await shot(page, info, '90-sicala-update-card')
  let project = await api(page, 'GET', `/projects/${faro}`)
  expect((project.data as { data: { logline: string | null } }).data.logline).toBeNull()
  await confirmCard(fill, es)
  project = await api(page, 'GET', `/projects/${faro}`)
  expect((project.data as { data: { logline: string | null } }).data.logline).toBe(
    'A lighthouse keeper refuses to leave.',
  )

  // One person on two projects: one card naming both.
  await send(`Put ${member.id} on ${faro} and ${costa}`)
  const people = panel.getByTestId('proposal-add_project_people').last()
  await expect(people.getByTestId('proposal-projects')).toContainText(`Faro ${info.project.name}`)
  await expect(people.getByTestId('proposal-projects')).toContainText(`Costa ${info.project.name}`)
  await confirmCard(people, es)

  // A page to open: a button; nothing opens until it is pressed.
  await send(`Open the budget of ${faro}`)
  const open = panel.getByTestId('sicala-open-project').last()
  await expect(open).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '91-sicala-open-page')
  await open.click()
  // CH-001 part 5 (C3): the project opens on its Budget tab, and that tab has the focus (was: the
  // project's address, the page scrolled to the budget section).
  await expect(page).toHaveURL(new RegExp(`/projects/${faro}\\?tab=budget$`))
  await expect(page.getByTestId('tab-budget')).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByTestId('tab-budget')).toBeFocused()
  await expect(page.getByTestId('budget')).toBeVisible()
  await checks.assertClean()
})

test('a file dropped into the conversation is filed into a project; a long PDF shows the cost note first', async ({
  page,
}, info) => {
  test.skip(
    info.project.name !== 'desktop',
    'The paperclip and the documents run once, on desktop.',
  )
  test.setTimeout(240_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  await intoAcme(page, es)
  const faro = await newProject(page, `Files ${run.id}`)
  const { panel, send } = await openPanel(page)

  // The paperclip: checked as an upload, private to the person.
  await panel.getByTestId('sicala-file-input').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(panel.getByTestId('sicala-file-ready')).toBeVisible({ timeout: 30_000 })
  await expect(panel.getByTestId('sicala-files')).toContainText(
    es ? 'Solo tú ves estos archivos.' : 'Only you see these files.',
  )
  await expectAccessible(page)
  const conversations = await api(page, 'GET', '/company/sicala/conversations')
  const conversation = (conversations.data as { data: { id: string }[] }).data[0]!.id
  const files = await api(page, 'GET', `/company/sicala/conversations/${conversation}/files`)
  const file = (files.data as { data: { id: string }[] }).data[0]!.id

  await send(`File ${file} into ${faro}`)
  const place = panel.getByTestId('proposal-place_file').last()
  await expect(place.getByTestId('proposal-collection')).toHaveText(es ? 'Guiones' : 'Scripts')
  await confirmCard(place, es)
  await page.goto(`/projects/${faro}`)
  await openTab(page, 'documents')
  await expect(page.getByTestId('documents-scripts')).toContainText('Treatment')

  // A 130-page text PDF: Discuss shows what reading it costs before anything is sent.
  await page
    .getByTestId('project-documents')
    .getByTestId('documents-upload-scripts')
    .setInputFiles(`${DOCUMENTS}long-script.pdf`)
  const long = page.locator('[data-test^="document-"]', { hasText: 'long-script.pdf' }).first()
  await expect(long.getByTestId('document-discuss')).toBeVisible({ timeout: 30_000 })
  await long.getByTestId('document-discuss').click()
  // CH-007 F7: the company's costs are hidden (the default): the share of the allowance, no amount.
  await expect(panel.getByTestId('sicala-cost-note')).toContainText(
    es
      ? 'Leer estos documentos usará aproximadamente el'
      : 'Reading these documents will use about',
  )
  await expect(panel.getByTestId('sicala-cost-note')).not.toContainText('$')
  await expectAccessible(page)
  await shot(page, info, '92-sicala-cost-note')
  await send('Read the long one')
  await expect(panel.getByTestId('sicala-reply').last()).toContainText('I read it whole.')
  await checks.assertClean()
})

test('a cover from a PDF page; a scanned PDF transcribed after its cost is shown', async ({
  page,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'Covers and transcription run once, on desktop.')
  test.setTimeout(240_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  await intoAcme(page, es)
  const faro = await newProject(page, `Pages ${run.id}`)
  await page.goto(`/projects/${faro}`)
  await openTab(page, 'documents')
  const docs = page.getByTestId('project-documents')

  // A scanned PDF: marked, transcribed from its row after the cost is shown, then marked again.
  await docs.getByTestId('documents-upload-scripts').setInputFiles(`${DOCUMENTS}scanned.pdf`)
  const scanned = page.locator('[data-test^="document-"]', { hasText: 'scanned.pdf' }).first()
  await expect(scanned.getByTestId('document-reading-scanned')).toBeVisible({ timeout: 30_000 })
  await scanned.getByTestId('document-transcribe').click()
  const dialog = page.getByRole('dialog')
  // CH-007 F7: the share of this month's allowance, no amount (the company's costs are hidden).
  await expect(dialog.getByTestId('transcribe-cost')).toContainText(
    es ? 'Usará aproximadamente el' : 'It will use about',
  )
  await expect(dialog.getByTestId('transcribe-cost')).not.toContainText('$')
  await expectAccessible(page)
  await shot(page, info, '93-transcribe-cost')
  await dialog.getByTestId('transcribe-start').click()
  await expect(scanned.getByTestId('document-reading-transcribed')).toBeVisible({
    timeout: 60_000,
  })

  // A cover from a page of a PDF: the pages as thumbnails, then one chosen.
  await docs.getByTestId('documents-upload-pitch_deck').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  const deck = page.locator('[data-test^="document-"]', { hasText: 'one-pager.pdf' }).first()
  await expect(deck).toContainText(es ? '2 páginas' : '2 pages', { timeout: 30_000 })
  // L4 (live-ai run 2, Pedram's ruling): a deck with little text (30 characters on 2 pages, read as
  // "scanned") is read as pages, so it shows no scan badge and no Transcribe.
  await expect(deck.locator('[data-test^="document-reading-"]')).toHaveCount(0)
  await expect(deck.getByTestId('document-transcribe')).toHaveCount(0)
  await shotOf(docs, info, '95-deck-no-scan-badge')
  await page.goto(`/projects/${faro}/edit`)
  const picker = page.getByTestId('cover-from-pdf')
  await picker.getByTestId('cover-pdf-select').selectOption({ label: 'one-pager.pdf' })
  await expect(picker.getByTestId('cover-pdf-page-2')).toBeVisible({ timeout: 30_000 })
  await expectAccessible(page)
  await shot(page, info, '94-cover-from-pdf')
  await picker.getByTestId('cover-pdf-page-1').click()
  await expect
    .poll(
      async () =>
        ((await api(page, 'GET', `/projects/${faro}`)).data as { data: { cover: unknown } }).data
          .cover !== null,
      { timeout: 30_000 },
    )
    .toBe(true)
  await checks.assertClean()
})
