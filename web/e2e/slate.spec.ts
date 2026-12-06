// P2-01 (D11): the Slate. Create a project, fill its page (checklist, link, comment), move it by
// drag (desktop), by keyboard (desktop) and with the Move menu (phone), filter, archive and
// restore; a stage conflict between two browser contexts (C2); a project of another company and a
// company switch on a project page (C3); the company's own formats in Settings (C7). Desktop in
// English, phone in Spanish. Every overlay opened is checked with expectOverlay.
import type { Locator, Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  expectCardFits,
  expectOverlay,
  guard,
  openSidebar,
  readRun,
  shot,
  test,
} from './support'

async function chooseAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
}

/** The board's column for a stage. */
const column = (page: Page, stage: string) => page.getByTestId(`column-${stage}`)
/**
 * CH-007 F2: a native HTML5 drag between columns that are not on screen together (the board must
 * scroll between them, which a mouse drag in the test browser does not survive): the browser's own
 * drag events with a real DataTransfer, dispatched on the card and then on the column.
 */
async function html5Drag(page: Page, source: Locator, target: Locator): Promise<void> {
  const data = await page.evaluateHandle(() => new DataTransfer())
  await source.dispatchEvent('dragstart', { dataTransfer: data })
  await target.dispatchEvent('dragover', { dataTransfer: data })
  await target.dispatchEvent('drop', { dataTransfer: data })
  await source.dispatchEvent('dragend', { dataTransfer: data }).catch(() => undefined)
}
const cardIn = (page: Page, stage: string, title: string) =>
  column(page, stage).locator('[data-project]', { hasText: title })

test('the Slate: create, fill, move by drag, keyboard and menu, filter, archive and restore', async ({
  page,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const phone = project === 'phone'
  const checks = guard(page)
  const title = `Border ${project} ${run.id}`

  // chooseAcme leaves the phone drawer open: the Slate link is in it. CH-007 F4: one menu item,
  // Slate, opening the Board tab; the tabs Board | List | Greenlight at the top.
  await chooseAcme(page, es)
  await page.getByTestId('nav-slate').click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(
    es ? 'Slate de desarrollo' : 'Development slate',
  )
  await expect(page.getByTestId('slate-tabs').getByRole('link')).toHaveText(
    es ? ['Tablero', 'Lista', 'Luz verde'] : ['Board', 'List', 'Greenlight'],
  )
  await expect(page.getByTestId('slate-tab-board')).toHaveAttribute('aria-current', 'page')
  // CH-007 F2: eight stages and Archived, the last, collapsed to its count.
  await expect(page.locator('[data-column]')).toHaveCount(9)
  await expect(page.getByTestId('archived-toggle')).toHaveAttribute('aria-expanded', 'false')

  // Create: the dialog, then the project's own page.
  await page.getByTestId('new-project').click()
  const dialog = page.getByRole('dialog')
  await expectOverlay(page, dialog, { name: 'new project dialog' })
  await page.getByTestId('new-title').fill(title)
  await page
    .getByTestId('new-logline')
    .fill('A prosecutor pulls one thread and unravels a conspiracy.')
  await page.getByTestId('new-genre').selectOption('c:thriller')
  await expectAccessible(page)
  await shot(page, info, '40-slate-new')
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  // CH-001 part 5: the title is in the header card, above the tabs; the stage bar marks Idea.
  await expect(page.getByTestId('project-header')).toContainText(title)
  await expect(page.getByTestId('project-stage')).toHaveText('Idea')
  await expect(page.getByTestId('stage-step-idea')).toHaveAttribute('aria-current', 'step')
  // Walk F6: format and genre each under their own name. Walk F4: Projects is highlighted.
  await expect(page.getByTestId('detail-format')).toContainText(es ? 'Formato' : 'Format')
  await expect(page.getByTestId('detail-format')).toContainText(es ? 'Serie' : 'Series')
  await expect(page.getByTestId('detail-genre')).toContainText(es ? 'Género' : 'Genre')
  await expect(page.getByTestId('detail-genre')).toContainText('Thriller')
  await openSidebar(page)
  await expect(page.getByTestId('nav-slate')).toHaveAttribute('aria-current', 'page')
  if (phone) await page.keyboard.press('Escape')

  // The checklist: two ticks, each with who and when.
  await page.getByTestId('check-dev_deck').check()
  await expect(page.getByTestId('check-who-dev_deck')).toContainText(run.owners[project]!.name)
  await page.getByTestId('check-dev_script').check()
  await expect(page.getByTestId('checklist-progress')).toContainText('2/27')

  // A link (https:// added) and a comment.
  await page.getByTestId('link-label').fill(es ? 'Tráiler' : 'Trailer')
  await page.getByTestId('link-url').fill('vimeo.com/123456')
  await page.getByTestId('link-add').click()
  await expect(
    page.getByTestId('links').locator('a', { hasText: es ? 'Tráiler' : 'Trailer' }),
  ).toHaveAttribute('href', 'https://vimeo.com/123456')
  await page.getByTestId('comment-body').fill(es ? 'Buen logline.' : 'Strong logline.')
  await page.getByTestId('comment-post').click()
  await expect(page.getByTestId('comments')).toContainText(es ? 'Buen logline.' : 'Strong logline.')
  await expectAccessible(page)
  // No sideways scrolling of the page at any width (a wide header pushed the phone's dialogs off).
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)
  await shot(page, info, '41-slate-project')

  // Delete the comment: confirmed first.
  await page.getByTestId('comment-delete').first().click()
  const confirmDelete = page.getByRole('alertdialog').or(page.getByRole('dialog'))
  await expectOverlay(page, confirmDelete, { name: 'delete comment confirm' })
  await page.getByTestId('confirm-ok').click()
  await expect(page.getByTestId('comments')).not.toContainText(
    es ? 'Buen logline.' : 'Strong logline.',
  )

  // The board: the card is in Idea with its checklist bar. Walk F5: the button says where it goes.
  await expect(page.getByTestId('project-back')).toHaveAccessibleName(
    es ? 'Volver al tablero' : 'Back to board',
  )
  await page.getByTestId('project-back').click()
  await expect(cardIn(page, 'idea', title)).toBeVisible()
  await expect(cardIn(page, 'idea', title).getByTestId('card-progress')).toContainText('7%')

  if (!phone) {
    // Drag to Development.
    await cardIn(page, 'idea', title).getByTestId('card-link').dragTo(column(page, 'development'))
    await expect(cardIn(page, 'development', title)).toBeVisible()
    // Keyboard: Space, Right, Space → Packaging, announced.
    await cardIn(page, 'development', title).getByTestId('card-link').focus()
    // Walk F7: a card with keyboard focus shows the keys.
    await expect(cardIn(page, 'development', title).getByTestId('card-hint')).toContainText(
      es ? 'Espacio para tomarlo' : 'Space to pick up',
    )
    await page.keyboard.press('Space')
    await expect(page.getByTestId('live-region')).toContainText(
      es ? `${title} seleccionado` : `Picked up ${title}`,
    )
    await page.keyboard.press('ArrowRight')
    await expect(page.getByTestId('live-region')).toHaveText(
      es ? 'Sobre Empaquetado.' : 'Over Packaging.',
    )
    await page.keyboard.press('Space')
    await expect(cardIn(page, 'packaging', title)).toBeVisible()
    await expect(page.getByTestId('live-region')).toHaveText(
      es ? `${title} movido a Empaquetado.` : `${title} moved to Packaging.`,
    )
  } else {
    // Phone: the stage strip, and the Move menu (no touch dragging).
    await expect(page.getByTestId('stage-strip')).toBeVisible()
    const trigger = cardIn(page, 'idea', title).getByTestId('card-move')
    await trigger.click()
    const menu = page.getByRole('menu')
    await expectOverlay(page, menu, { name: 'move menu', trigger })
    await shot(page, info, '42-slate-move-menu')
    await page.getByTestId('menu-packaging').click()
    await page.getByTestId('strip-packaging').click()
    await expect(cardIn(page, 'packaging', title)).toBeVisible()
  }
  await expectAccessible(page)
  // Walk F2 at this project's width (desktop 1280, phone 375): the board meets the viewport's
  // bottom and the page itself does not scroll.
  const viewport = page.viewportSize()!
  const board = (await page.getByTestId('board').boundingBox())!
  expect(Math.abs(board.y + board.height - viewport.height)).toBeLessThan(2)
  expect(
    await page.evaluate(() => document.documentElement.scrollHeight <= window.innerHeight + 1),
  ).toBe(true)
  await shot(page, info, '43-slate-board')

  // Filter: search by a word of the logline, then by format; the address keeps the filters.
  await page.getByTestId('filter-search').fill('prosecutor')
  await expect(page).toHaveURL(/q=prosecutor/)
  await expect(cardIn(page, 'packaging', title)).toBeVisible()
  await page.getByTestId('filter-format').selectOption('film')
  await expect(page.locator('[data-project]', { hasText: title })).toHaveCount(0)
  await page.getByTestId('filter-clear').click()
  await expect(cardIn(page, 'packaging', title)).toBeVisible()

  // Archive (owner): confirmed; it leaves the board; the list finds it under Archived; restore.
  await cardIn(page, 'packaging', title).getByTestId('card-link').click()
  await page.getByTestId('project-archive').click()
  const confirmArchive = page.getByRole('alertdialog').or(page.getByRole('dialog'))
  await expectOverlay(page, confirmArchive, { name: 'archive confirm' })
  await page.getByTestId('confirm-ok').click()
  await expect(page.getByTestId('project-archived')).toBeVisible()
  await expect(page.getByTestId('project-edit')).toHaveCount(0)
  await shot(page, info, '44-slate-archived')
  await page.goto('/slate')
  await expect(page.getByTestId('board')).toBeVisible()
  await expect(page.locator('[data-project]', { hasText: title })).toHaveCount(0)
  await page.goto('/projects?archived=1')
  const row = page.locator('[data-test^="project-row-"]', { hasText: title })
  await expect(row).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '45-slate-list-archived')
  await row.getByRole('link', { name: title }).click()
  await expect(page.getByTestId('project-back')).toHaveAccessibleName(
    es ? 'Volver a proyectos' : 'Back to projects',
  )
  await page.getByTestId('project-restore').click()
  await expect(page.getByTestId('project-archived')).toHaveCount(0)
  await expect(page.getByTestId('project-stage')).toHaveText(es ? 'Empaquetado' : 'Packaging')

  // CH-007 F2: the board's Archived column. In: asked first, then archived (desktop by drag, a
  // phone by the ⋯ menu); out: onto a stage, restored there.
  await page.goto('/slate')
  await expect(cardIn(page, 'packaging', title)).toBeVisible()
  if (!phone) {
    await html5Drag(
      page,
      cardIn(page, 'packaging', title).getByTestId('card-link'),
      page.getByTestId('column-archived'),
    )
  } else {
    await expect(page.getByTestId('strip-archived')).toBeVisible()
    await cardIn(page, 'packaging', title).getByTestId('card-move').click()
    await page.getByTestId('menu-archived').click()
  }
  const confirmBoard = page.getByRole('alertdialog').or(page.getByRole('dialog'))
  await expectOverlay(page, confirmBoard, { name: 'board archive confirm' })
  await page.getByTestId('confirm-ok').click()
  await expect(page.locator('[data-project]', { hasText: title })).toHaveCount(0)
  await expect(page.getByTestId('count-archived')).not.toHaveText('0')
  await expectAccessible(page)
  if (phone) await page.getByTestId('strip-archived').click()
  await shot(page, info, 'ch7-board-archived-collapsed')
  await page.getByTestId('archived-toggle').click()
  await expect(page.getByTestId('archived-toggle')).toHaveAttribute('aria-expanded', 'true')
  const archivedCard = page
    .getByTestId('column-body-archived')
    .locator('[data-project]', { hasText: title })
  await expect(archivedCard).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'ch7-board-archived-expanded')
  if (!phone) {
    await html5Drag(page, archivedCard.getByTestId('card-link'), column(page, 'development'))
  } else {
    await archivedCard.getByTestId('card-move').click()
    await page.getByTestId('menu-development').click()
    await page.getByTestId('strip-development').click()
  }
  await expect(cardIn(page, 'development', title)).toBeVisible()
  await expect(archivedCard).toHaveCount(0)
  await expect(page.getByTestId('live-region')).toContainText(
    es ? 'se ha restaurado en Desarrollo' : 'is restored to Development',
  )

  // CH-011 X7: a column collapses to a strip (name and count), remembered after a reload; a card
  // dragged onto the collapsed column still lands there.
  const financing = column(page, 'financing')
  const before = Number(await page.getByTestId('count-financing').textContent())
  await page.getByTestId('collapse-financing').click()
  await expect(financing).toHaveClass(/col--collapsed/)
  await page.reload()
  await expect(column(page, 'financing')).toHaveClass(/col--collapsed/)
  // Archived was opened above: that is remembered too.
  await expect(page.getByTestId('archived-toggle')).toHaveAttribute('aria-expanded', 'true')
  if (!phone) {
    // The card by its title wherever it is (it ends inside the collapsed column, hidden but there).
    await html5Drag(
      page,
      page.locator('[data-project]', { hasText: title }).getByTestId('card-link'),
      column(page, 'financing'),
    )
    await expect(page.getByTestId('count-financing')).toHaveText(String(before + 1))
  }
  await expectAccessible(page)
  await shot(page, info, 'ch11-board-collapsed')
  await page.getByTestId('collapse-financing').click()
  await expect(column(page, 'financing')).not.toHaveClass(/col--collapsed/)

  await checks.assertClean()
})

test('a stage conflict between two browser contexts is shown and announced (C2)', async ({
  page,
  browser,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'Desktop: dragging in two contexts.')
  const run = readRun()
  const checks = guard(page)
  const es = String(info.project.metadata.locale) === 'es'
  const title = `Race ${run.id}`
  await chooseAcme(page, es)

  // The same owner on a second device, with the board open before the first device moves the card.
  const other = await browser.newContext({
    storageState: 'e2e/.auth/desktop.json',
    viewport: { width: 1280, height: 800 },
  })
  const stale = await other.newPage()
  await stale.goto('/')
  await stale
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })

  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\//)

  await stale.goto('/slate')
  await expect(cardIn(stale, 'idea', title)).toBeVisible()

  // Device one moves it to Financing. CH-001 part 4: at 1920 px, where the Financing column is on
  // screen (the shell's 280 sidebar and 32 padding put its middle past 1280).
  await page.setViewportSize({ width: 1920, height: 1080 })
  await page.goto('/slate')
  await cardIn(page, 'idea', title).getByTestId('card-link').dragTo(column(page, 'financing'))
  await expect(cardIn(page, 'financing', title)).toBeVisible()

  // Device two, still showing Idea, moves it to Production with the Move menu (native drag does
  // not run in a second headless context): refused; the card goes to Financing, a message says
  // so, and the live region announces it.
  const refused = stale.waitForResponse((r) => r.url().endsWith('/stage') && r.status() === 409)
  await stale.bringToFront()
  await cardIn(stale, 'idea', title).getByTestId('card-move').click()
  await stale.getByTestId('menu-production').click()
  await refused
  const message = es
    ? `Alguien movió ${title} a Financiación antes que tú. Ahora se muestra allí.`
    : `Someone moved ${title} to Financing before you. It is shown there now.`
  await expect(cardIn(stale, 'financing', title)).toBeVisible()
  await expect(stale.getByTestId('live-region')).toHaveText(message)
  await expect(stale.getByText(message).first()).toBeVisible()
  await shot(stale, info, '46-slate-conflict')
  await other.close()
  await checks.assertClean()
})

test('at 1280 px a card reaches a column that is off screen, by the Move menu and by the keyboard (CH-001 part 4)', async ({
  page,
}, info) => {
  test.skip(
    info.project.name !== 'desktop',
    'Desktop at 1280 px; the phone has its own Move menu test.',
  )
  const run = readRun()
  const checks = guard(page)
  const es = String(info.project.metadata.locale) === 'es'
  const title = `Far ${run.id}`
  await chooseAcme(page, es)
  await page.setViewportSize({ width: 1280, height: 800 })
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\//)
  await page.goto('/slate')

  // Delivered, the last column, is outside the 1280 px viewport.
  const far = (await column(page, 'delivered').boundingBox())!
  expect(far.x, 'Delivered starts off screen at 1280').toBeGreaterThan(1280)

  // The Move menu: Idea to Delivered.
  await cardIn(page, 'idea', title).getByTestId('card-move').click()
  await page.getByTestId('menu-delivered').click()
  await expect(cardIn(page, 'delivered', title)).toHaveCount(1)
  await expect(cardIn(page, 'idea', title)).toHaveCount(0)

  // The keyboard: Space, Left twice, Space: Delivered to Production (also off screen), announced.
  await cardIn(page, 'delivered', title).getByTestId('card-link').focus()
  await page.keyboard.press('Space')
  await page.keyboard.press('ArrowLeft')
  await page.keyboard.press('ArrowLeft')
  await expect(page.getByTestId('live-region')).toHaveText(
    es ? 'Sobre Producción.' : 'Over Production.',
  )
  await page.keyboard.press('Space')
  await expect(cardIn(page, 'production', title)).toHaveCount(1)
  await expect(cardIn(page, 'delivered', title)).toHaveCount(0)
  await expect(page.getByTestId('live-region')).toHaveText(
    es ? `${title} movido a Producción.` : `${title} moved to Production.`,
  )
  await checks.assertClean()
})

test('a project of another company, or a wrong address, has its own page; switching company goes to the board (C3)', async ({
  page,
}, info) => {
  const es = String(info.project.metadata.locale) === 'es'
  const run = readRun()
  const checks = guard(page)
  await chooseAcme(page, es)

  // A made-up id: the designed "not here" state, with ways back.
  await page.goto('/projects/0192f0c8-0000-7000-8000-000000000999')
  await expect(page.getByTestId('project-missing')).toBeVisible()
  await expect(page.getByTestId('missing-board')).toBeVisible()
  await expectAccessible(page)

  // A project of Acme, opened while Beta is the company: not here either.
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await page.getByTestId('new-title').fill(`Switch ${info.project.name} ${run.id}`)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  const url = page.url()
  // Switching company on the project page goes to the new company's board.
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Beta Studio · Propietario' : 'Beta Studio · Owner' })
  await expect(page).toHaveURL(/\/slate$/)
  await page.goto(url)
  await expect(page.getByTestId('project-missing')).toBeVisible()
  await checks.assertClean()
})

test("the company's own formats: add in Settings, use, rename, hide (C7)", async ({
  page,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'Desktop: one Settings walk per run.')
  const run = readRun()
  const checks = guard(page)
  const format = `Telenovela ${run.id}`
  const renamed = `Telenovela clásica ${run.id}`
  const title = `Own format ${run.id}`
  await chooseAcme(page, String(info.project.metadata.locale) === 'es')

  await page.goto('/company/settings')
  await page.getByTestId('option-add-formats').fill(format)
  await page.getByTestId('option-add-formats-save').click()
  const option = page.getByTestId('options-formats').locator('li.opts__row', { hasText: format })
  await expect(option).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '47-settings-formats')

  // Use it for a project; the filter offers it.
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await page.getByTestId('new-format').selectOption({ label: format })
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page.getByTestId('one-pager')).toContainText(format)
  await page.goto('/projects')
  await page.getByTestId('filter-format').selectOption({ label: format })
  await expect(page.locator('[data-test^="project-row-"]', { hasText: title })).toBeVisible()

  // In use: no Delete. Rename it: the project shows the new name. Hide it: gone from the create
  // dialog, kept on the project.
  await page.goto('/company/settings')
  await expect(option.getByTestId('option-delete')).toHaveCount(0)
  await option.getByTestId('option-rename').click()
  await page.getByTestId('option-rename-input').fill(renamed)
  await page.getByTestId('option-rename-save').click()
  const renamedRow = page
    .getByTestId('options-formats')
    .locator('li.opts__row', { hasText: renamed })
  await expect(renamedRow).toBeVisible()
  await renamedRow.getByTestId('option-hide').click()
  await expect(renamedRow.getByTestId('option-show')).toBeVisible()
  await page.goto('/projects')
  await page
    .locator('[data-test^="project-row-"]', { hasText: title })
    .getByRole('link', { name: title })
    .click()
  await expect(page.getByTestId('one-pager')).toContainText(renamed)
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await expect(page.getByTestId('new-format').locator('option', { hasText: renamed })).toHaveCount(
    0,
  )
  await checks.assertClean()
})

test('the board fills the viewport: columns of at least 256 px that scroll sideways inside the board, columns to the bottom, a long column scrolls inside (walk F1, F2; CH-001 option A)', async ({
  page,
}, info) => {
  test.skip(
    info.project.name !== 'desktop',
    'Desktop widths; the phone layout is in the first test.',
  )
  const run = readRun()
  const checks = guard(page)
  await chooseAcme(page, String(info.project.metadata.locale) === 'es')

  // Thirty projects in Delivered, through the API with this browser's own sign-in.
  await page.evaluate(async (prefix) => {
    const headers = {
      Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
      'X-Company': localStorage.getItem('prodmee.company') ?? '',
      'Content-Type': 'application/json',
      Accept: 'application/json',
    }
    for (let i = 1; i <= 30; i++) {
      const created = await fetch('/api/v1/projects', {
        method: 'POST',
        headers,
        body: JSON.stringify({ title: `${prefix} ${i}`, format: { code: 'film' } }),
      }).then((r) => r.json())
      for (const [from, to] of [
        ['idea', 'development'],
        ['development', 'packaging'],
        ['packaging', 'financing'],
        ['financing', 'preproduction'],
        ['preproduction', 'production'],
        ['production', 'postproduction'],
        ['postproduction', 'delivered'],
      ]) {
        await fetch(`/api/v1/projects/${created.data.id}/stage`, {
          method: 'POST',
          headers,
          body: JSON.stringify({ from, to }),
        })
      }
    }
  }, `Tall ${run.id}`)

  // Walk G3: the fullest card (long title and tagline, every person, the widest budget, progress).
  const fullest = `Fullest ${run.id} with a title long enough to need two lines on the card`
  await page.evaluate(async (title) => {
    const headers = {
      Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
      'X-Company': localStorage.getItem('prodmee.company') ?? '',
      'Content-Type': 'application/json',
      Accept: 'application/json',
    }
    const created = await fetch('/api/v1/projects', {
      method: 'POST',
      headers,
      body: JSON.stringify({
        title,
        format: { code: 'film' },
        budgetTier: '10_20m',
        tagline: 'A farewell party nobody wants to end, told over one long night in Madrid.',
      }),
    }).then((r) => r.json())
    for (const item of ['dev_deck', 'dev_bible', 'dev_script', 'dev_rights']) {
      await fetch(`/api/v1/projects/${created.data.id}/checklist/${item}`, {
        method: 'PUT',
        headers,
        body: JSON.stringify({ done: true }),
      })
    }
    const members = await fetch('/api/v1/company/members?limit=100', { headers }).then((r) =>
      r.json(),
    )
    for (const m of members.data as { id: string; status: string }[]) {
      if (m.status !== 'active') continue
      await fetch(`/api/v1/projects/${created.data.id}/people`, {
        method: 'POST',
        headers,
        body: JSON.stringify({ membershipId: m.id }),
      })
    }
  }, fullest)

  // The e2e company has three people; the board's answer is widened so the card shows four
  // avatars and "+10" (the most the row has to hold).
  await page.route('**/api/v1/projects?*', async (route) => {
    const response = await route.fetch()
    const body = (await response.json()) as {
      data: { title: string; people: unknown[]; peopleCount: number }[]
    }
    for (const p of body.data) {
      if (p.title === fullest && p.people.length > 0) {
        p.people = [0, 1, 2, 3].map((i) => ({
          ...(p.people[i % p.people.length] as object),
          id: `0192f0c8-0000-7000-8000-00000000000${i}`,
        }))
        p.peopleCount = 14
      }
    }
    await route.fulfill({ response, json: body })
  })

  for (const [width, height] of [
    [1920, 1080],
    [1440, 900],
    [1280, 800],
  ] as const) {
    await page.setViewportSize({ width, height })
    await page.goto('/slate')
    await expect(
      page.locator('[data-project]', { hasText: fullest }).getByTestId('people-more'),
    ).toHaveText('+10')
    await expect(column(page, 'delivered').locator('[data-project]').first()).toBeVisible()
    await expectCardFits(page, fullest, `${width}`)
    const board = (await page.getByTestId('board').boundingBox())!
    // The board's bottom edge meets the viewport's, and the page itself does not scroll.
    expect(Math.abs(board.y + board.height - height), `${width}: board bottom`).toBeLessThan(2)
    const pageScrolls = await page.evaluate(
      () => document.documentElement.scrollHeight > window.innerHeight + 1,
    )
    expect(pageScrolls, `${width}: the page does not scroll`).toBe(false)
    // Every column reaches the board's bottom.
    for (const stage of ['idea', 'delivered']) {
      const col = (await column(page, stage).boundingBox())!
      expect(
        board.y + board.height - (col.y + col.height),
        `${width}: ${stage} column to the bottom`,
      ).toBeLessThan(20)
    }
    // CH-001 part 3 (option A, Pedram): every column is at least 256 px wide; eight of them do not
    // fit at 1920, 1440 or 1280, so the board scrolls sideways inside its own box and the page
    // itself never does. (Was: at 1920 all eight inside the viewport, no sideways scroll.)
    for (const stage of ['idea', 'development', 'delivered']) {
      const col = (await column(page, stage).boundingBox())!
      expect(col.width, `${width}: ${stage} at least 256 wide`).toBeGreaterThanOrEqual(256)
    }
    const scrollsSideways = await page
      .getByTestId('board')
      .evaluate((el) => el.scrollWidth > el.clientWidth + 1)
    expect(scrollsSideways, `${width}: the board scrolls sideways`).toBe(true)
    const pageSideways = await page.evaluate(
      () => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    )
    expect(pageSideways, `${width}: the page does not scroll sideways`).toBe(false)
    // CH-001 part 3: the board alone at 1920 and 1440 (compared with docs/design/board.png).
    if (width !== 1280) await shot(page, info, `49-slate-board-${width}`)
    // Thirty cards: the column scrolls inside itself; its header stays in place.
    const body = page.getByTestId('column-body-delivered')
    const header = column(page, 'delivered').locator('.col__head')
    const before = (await header.boundingBox())!
    expect(await body.evaluate((el) => el.scrollHeight > el.clientHeight)).toBe(true)
    await body.evaluate((el) => el.scrollTo(0, el.scrollHeight))
    expect(await body.evaluate((el) => el.scrollTop > 0)).toBe(true)
    expect((await header.boundingBox())!.y).toBe(before.y)
  }
  await shot(page, info, '48-slate-board-1280')
  // CI fix: the fullest card at phone width too (the phone column is 256 px, CH-001 part 3).
  await page.setViewportSize({ width: 375, height: 812 })
  await page.goto('/slate')
  await expect(
    page.locator('[data-project]', { hasText: fullest }).getByTestId('people-more'),
  ).toHaveText('+10')
  await expectCardFits(page, fullest, '375')
  await page.unroute('**/api/v1/projects?*')
  await checks.assertClean()
})

test('New project: Create pressed before the format list arrives waits for it, then creates (P2-04 re-walk STOP)', async ({
  page,
}, info) => {
  // The failing run (slate-coproduction, board run 3): /slate/meta answered 150 ms after the page
  // loaded and Create was pressed before it; the empty, required Formato select made the browser
  // refuse the form. Here the list is held back 1.5 s and Create is pressed at once.
  const run = readRun()
  const checks = guard(page)
  await chooseAcme(page, String(info.project.metadata.locale) === 'es')
  let metaAt = 0
  await page.route('**/api/v1/slate/meta', async (route) => {
    const response = await route.fetch()
    await new Promise((r) => setTimeout(r, 1500))
    metaAt = Date.now()
    await route.fulfill({ response })
  })
  const posts: number[] = []
  page.on('request', (r) => {
    if (r.method() === 'POST' && new URL(r.url()).pathname === '/api/v1/projects') {
      posts.push(Date.now())
    }
  })
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  const dialog = page.getByRole('dialog')
  await expect(dialog).toBeVisible()
  // Not settled yet: busy, and Create cannot be pressed.
  await expect(dialog).toHaveAttribute('aria-busy', 'true')
  await expect(page.getByTestId('new-create')).toBeDisabled()
  await page.getByTestId('new-title').fill(`Early create ${info.project.name} ${run.id}`)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  expect(posts).toHaveLength(1)
  expect(metaAt).toBeGreaterThan(0)
  expect(posts[0]!).toBeGreaterThanOrEqual(metaAt)
  await page.unroute('**/api/v1/slate/meta')
  await checks.assertClean()
})
