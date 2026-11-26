// P2-04: sales, share links and showcases. The owner adds a buyer and two pitches, moves one and
// filters; a member sees only the pitch of the project they are on. The owner shares a project:
// a signed-out browser sees the one-pager without stage, budget or notes, and no documents until
// "share documents" is on (then Pitch deck only, never Budget); a signed-in browser's requests to
// the public API carry no token and no X-Company, and the company list is never asked for (C3); a
// new link stops the old one. A showcase with two projects opens signed out, card by card.
// Desktop in English, phone in Spanish; every page checked with axe.
import type { Locator, Page, Request, TestInfo } from '@playwright/test'

import {
  expect,
  expectAccessible,
  expectAccessibleCarousel,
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

// Walk F6: the searchable picker (PmCombobox). Type part of the label, then click the option.
async function pick(combo: Locator, label: string): Promise<void> {
  const input = combo.getByRole('combobox')
  await input.click()
  await input.fill(label)
  await combo.getByRole('option', { name: label, exact: true }).click()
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

  // The member creates the first project (the creator is on it, P2-01 D3), so no one is notified
  // (another spec counts the member's "added to a project" notifications).
  const memberContext = await secondPerson(browser, info)
  const mine = await memberContext.newPage()
  const memberChecks = guard(mine)
  await mine.goto('/')
  await signInByCode(mine, member.email, locale)
  await expect(mine.getByTestId('greeting')).toBeVisible()
  await newProject(mine, ours)

  await intoAcme(page, es)
  await newProject(page, hidden)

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
    await pick(dialog.getByTestId('pitch-project'), title)
    await pick(dialog.getByTestId('pitch-buyer'), buyer)
    await dialog.getByTestId('pitch-save').click()
    await expect(dialog).toBeHidden()
  }
  const card = (title: string) => page.locator('[data-pitch]', { hasText: title })
  // Both pitches listed: the list has reloaded after the second (the board stays while it does).
  for (const title of [ours, hidden]) {
    await expect(
      page.getByTestId('sales-col-preparing').locator('[data-pitch]', { hasText: title }),
    ).toBeVisible()
  }

  // Move: drag on desktop, the status menu on a phone (and for keyboards).
  if (info.project.name === 'desktop') {
    await card(ours).dragTo(page.getByTestId('sales-col-sent'))
  } else {
    // TD-070: the label in the project's language.
    await card(ours)
      .getByTestId('pitch-status')
      .selectOption({ label: es ? 'Enviado' : 'Sent' })
  }
  await expect(
    page.getByTestId('sales-col-sent').locator('[data-pitch]', { hasText: ours }),
  ).toBeVisible()
  // Walk F3: each filter shows its whole text, in Spanish at phone width too ("Todos los proyectos").
  for (const id of ['sales-filter-project', 'sales-filter-buyer']) {
    const cut = await page
      .getByTestId(id)
      .getByRole('combobox')
      .evaluate((el) => el.scrollWidth > el.clientWidth)
    expect(cut, `${id} text not cut`).toBe(false)
  }
  await pick(page.getByTestId('sales-filter-project'), hidden)
  await expect(card(ours)).toHaveCount(0)
  await expect(card(hidden)).toBeVisible()
  await expect(page.getByTestId('sales-filter-shown')).toHaveText(es ? '1 visible' : '1 shown')
  await expectAccessible(page)
  await page.getByTestId('sales-filter-clear').click()
  await expect(card(ours)).toBeVisible()
  await expectAccessible(page)
  expect(await noHorizontalScroll(page)).toBe(true)
  await shot(page, info, '60-sales-pipeline')
  await checks.assertClean()

  // The member: only the pitch of the project they are on.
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
  await openTab(page, 'documents')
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
  await pick(form.getByTestId('showcase-projects'), title)
  await pick(form.getByTestId('showcase-projects'), second)
  await expect(form.getByTestId('combo-chip')).toHaveText([`1${title}`, `2${second}`])
  await expectAccessible(page)
  await shot(page, info, '65-showcase-dialog')
  await form.getByTestId('showcase-save').click()
  await expect(form).toBeHidden()
  const item = page.locator('[data-showcase]', { hasText: `Slate ${run.id}` })
  await expect(item).toContainText(`${title} · ${second}`)
  await expectAccessible(page)
  const showcasePath = new URL((await item.getByTestId('showcase-preview').getAttribute('href'))!)
    .pathname
  await client.goto(showcasePath)
  // CH-003: the showcase opens as a carousel. The second project is a side card: a click brings it
  // to the centre, a second click opens it.
  const showcase = client.getByTestId('public-showcase-carousel')
  await expect(client.getByTestId('carousel-thumbs').locator('li')).toHaveCount(2)
  await expectAccessibleCarousel(client)
  expect(await noHorizontalScroll(client)).toBe(true)
  await shot(client, info, '64-showcase-client')
  const secondCard = client.locator('[data-test^="public-card-"]', { hasText: second })
  await secondCard.click()
  await expect(showcase).toHaveAttribute('data-index', '1')
  await secondCard.click()
  await expect(client.getByTestId('public-one-pager')).toContainText(second)
  await client.getByTestId('public-back').click()
  await expect(showcase).toBeVisible()
  await clientChecks.assertClean()
  await outContext.close()
  await checks.assertClean()
})

/**
 * Re-walk G1: on each of the three tabs, one add button, on the tab row at the right, in the same
 * place on every tab; the top bar has the title and the count only; at 375 px the button is on
 * screen with no sideways scroll. Takes the screenshots of the three tabs (desktop or phone).
 */
async function addButtons(
  page: Page,
  info: TestInfo,
  width: number,
  state: 'empty' | 'data',
  counts: (string | RegExp)[],
  es: boolean,
): Promise<void> {
  // TD-070: the tabs by their name in the project's language.
  const tabs = [
    { tab: es ? 'Embudo' : 'Pipeline', button: 'new-pitch', shot: 'pipeline' },
    { tab: es ? 'Compradores' : 'Buyers', button: 'new-buyer', shot: 'buyers' },
    { tab: 'Showcases', button: 'new-showcase', shot: 'showcases' },
  ]
  const number = {
    empty: { pipeline: 66, buyers: 67, showcases: 68 },
    data: { pipeline: 69, buyers: 70, showcases: 71 },
  }
  const boxes = []
  for (const [i, t] of tabs.entries()) {
    const what = `${width} ${state} ${t.tab}`
    await page.getByRole('tab', { name: t.tab }).click()
    await expect(page.getByRole('tab', { name: t.tab })).toHaveAttribute('aria-selected', 'true')
    await expect(page.locator('.pm-page-header__count')).toHaveText(counts[i]!)
    await expect(
      page.locator('.pm-page-header').getByRole('button'),
      `${what}: none in the top bar`,
    ).toHaveCount(0)
    const row = page.getByTestId('tabs-actions')
    await expect(row.getByRole('button'), `${what}: one add button`).toHaveCount(1)
    await expect(row.getByTestId(t.button)).toBeVisible()
    await expect(
      page.locator('main button[data-test^="new-"]'),
      `${what}: no other add button`,
    ).toHaveCount(1)
    const button = (await row.getByTestId(t.button).boundingBox())!
    const list = (await page.getByRole('tablist').boundingBox())!
    expect(button.x, `${what}: on screen`).toBeGreaterThanOrEqual(0)
    expect(button.x + button.width, `${what}: on screen`).toBeLessThanOrEqual(width)
    expect(await noHorizontalScroll(page), `${what}: no sideways scroll`).toBe(true)
    if (width >= 1280) {
      // The same row as the tabs, right-aligned to the page's content.
      expect(
        Math.abs(button.y + button.height / 2 - (list.y + list.height / 2)),
        `${what}: on the tab row`,
      ).toBeLessThan(2)
      const main = (await page.locator('.sales').boundingBox())!
      expect(
        Math.abs(button.x + button.width - (main.x + main.width)),
        `${what}: at the right`,
      ).toBeLessThan(2)
    } else {
      // Narrow: it wraps under the tabs, still at the right, above the tab's content.
      expect(button.y, `${what}: under the tabs`).toBeGreaterThanOrEqual(list.y + list.height - 1)
    }
    boxes.push(button)
    await expectAccessible(page)
    await shot(page, info, `${number[state][t.shot as 'pipeline']}-sales-${t.shot}-${state}`, {
      project: width < 768 ? 'phone' : 'desktop',
      locale: String(info.project.metadata.locale),
    })
  }
  for (const box of boxes.slice(1)) {
    expect(
      Math.abs(box.y - boxes[0]!.y),
      `${width} ${state}: the same line on every tab`,
    ).toBeLessThan(2)
    expect(
      Math.abs(box.x + box.width - (boxes[0]!.x + boxes[0]!.width)),
      `${width} ${state}: the same right edge on every tab`,
    ).toBeLessThan(2)
  }
}

test('the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5)', async ({
  page,
}, info) => {
  test.skip(
    info.project.name !== 'desktop',
    'Every width is set here, phone included; the phone project walks the flow above.',
  )
  const run = readRun()
  // TD-070: the project's language, so the test passes in both language orders.
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  await intoAcme(page, es)

  // Empty: the answers of the three lists replaced by none (this company has pitches already).
  for (const path of ['pitches', 'buyers', 'showcases']) {
    await page.route(`**/api/v1/${path}`, (route) =>
      route.request().method() === 'GET' ? route.fulfill({ json: { data: [] } }) : route.fallback(),
    )
  }
  // F1 and re-walk G1, at a desktop and a phone width: six empty columns under the hint, which
  // has no button; one add button per tab on the tab row.
  for (const [width, height] of [
    [1280, 800],
    [375, 812],
  ] as const) {
    await page.setViewportSize({ width, height })
    await page.goto('/sales')
    await expect(page.locator('section[data-test^="sales-col-"]')).toHaveCount(6)
    await expect(page.getByTestId('sales-col-empty')).toHaveCount(6)
    await expect(page.getByTestId('sales-empty')).toContainText(
      es ? 'Aún no hay pitches' : 'No pitches yet',
    )
    await expect(page.getByTestId('sales-empty').getByRole('button')).toHaveCount(0)
    await expect(page.getByTestId('buyers-empty').getByRole('button')).toHaveCount(0)
    await addButtons(
      page,
      info,
      width,
      'empty',
      ['0 pitches', es ? '0 compradores' : '0 buyers', '0 showcases'],
      es,
    )
  }
  await page.setViewportSize({ width: 1280, height: 800 })
  for (const path of ['pitches', 'buyers', 'showcases']) await page.unroute(`**/api/v1/${path}`)

  // Thirty pitches in Sent: one project, thirty buyers, through the API with this sign-in.
  await page.evaluate(async (prefix) => {
    const headers = {
      Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
      'X-Company': localStorage.getItem('prodmee.company') ?? '',
      'Content-Type': 'application/json',
      Accept: 'application/json',
    }
    const project = await fetch('/api/v1/projects', {
      method: 'POST',
      headers,
      body: JSON.stringify({ title: `${prefix} project`, format: { code: 'film' } }),
    }).then((r) => r.json())
    for (let i = 1; i <= 30; i++) {
      const buyer = await fetch('/api/v1/buyers', {
        method: 'POST',
        headers,
        body: JSON.stringify({ platform: `${prefix} buyer ${i}` }),
      }).then((r) => r.json())
      await fetch('/api/v1/pitches', {
        method: 'POST',
        headers,
        body: JSON.stringify({
          projectId: project.data.id,
          buyerId: buyer.data.id,
          status: 'sent',
        }),
      })
    }
  }, `Tall ${run.id}`)

  for (const [width, height] of [
    [1920, 1080],
    [1440, 900],
    [1280, 800],
    [375, 812],
  ] as const) {
    const what = String(width)
    await page.setViewportSize({ width, height })
    await page.goto('/sales')
    await expect(page.getByTestId('sales-col-sent').getByTestId('pitch-card').first()).toBeVisible()
    const board = (await page.getByTestId('sales-board').boundingBox())!
    // The board's bottom edge meets the viewport's, and the page itself scrolls neither way.
    expect(Math.abs(board.y + board.height - height), `${what}: board bottom`).toBeLessThan(2)
    expect(
      await page.evaluate(() => document.documentElement.scrollHeight > window.innerHeight + 1),
      `${what}: the page does not scroll`,
    ).toBe(false)
    expect(await noHorizontalScroll(page), `${what}: no page sideways scroll`).toBe(true)
    // Every column reaches the board's bottom; the board scrolls sideways only when they do not fit.
    for (const status of ['preparing', 'passed']) {
      await page.getByTestId(`sales-col-${status}`).scrollIntoViewIfNeeded()
      const col = (await page.getByTestId(`sales-col-${status}`).boundingBox())!
      expect(
        board.y + board.height - (col.y + col.height),
        `${what}: ${status} column to the bottom`,
      ).toBeLessThan(20)
    }
    const fit = await page.getByTestId('sales-board').evaluate((el) => {
      const cols = [...el.querySelectorAll<HTMLElement>('section')]
      const gap = parseFloat(getComputedStyle(el).columnGap) || 0
      const need =
        cols.reduce((sum, c) => sum + parseFloat(getComputedStyle(c).minWidth), 0) +
        gap * (cols.length - 1)
      return { need, have: el.clientWidth, scrolls: el.scrollWidth > el.clientWidth + 1 }
    })
    expect(fit.scrolls, `${what}: sideways scroll only when the columns do not fit`).toBe(
      fit.need > fit.have + 1,
    )
    // CH-001 part 4 (0a, with the shell's 280 sidebar and 32 padding): every column is at least
    // 244 wide, so all six fit at 1920 (six of 244 and five gaps of 20 need 1564 of 1576 px);
    // narrower screens scroll sideways inside the board.
    for (const status of ['preparing', 'negotiation']) {
      const w = (await page.getByTestId(`sales-col-${status}`).boundingBox())!.width
      expect(w, `${what}: ${status} at least 244 wide`).toBeGreaterThanOrEqual(244)
    }
    if (width === 1920) expect(fit.scrolls, '1920: all six columns fit').toBe(false)
    if (width === 375) {
      expect(fit.scrolls, '375: the columns scroll sideways, as on the Board').toBe(true)
      await expect(page.getByTestId('sales-strip')).toBeVisible()
    }
    // Thirty cards: the column scrolls inside itself; its header stays in place.
    await page.getByTestId('sales-col-sent').scrollIntoViewIfNeeded()
    const body = page.getByTestId('sales-col-body-sent')
    const header = page.getByTestId('sales-col-sent').locator('.col__head')
    const before = (await header.boundingBox())!
    expect(await body.evaluate((el) => el.scrollHeight > el.clientHeight), `${what}: long`).toBe(
      true,
    )
    await body.evaluate((el) => el.scrollTo(0, el.scrollHeight))
    expect(await body.evaluate((el) => el.scrollTop > 0)).toBe(true)
    expect((await header.boundingBox())!.y).toBe(before.y)
    // F3: the filters side by side, one control height.
    const bar = page.getByTestId('sales-filters')
    const project = (await bar
      .getByTestId('sales-filter-project')
      .getByRole('combobox')
      .boundingBox())!
    const buyer = (await bar.getByTestId('sales-filter-buyer').getByRole('combobox').boundingBox())!
    const clear = (await bar.getByTestId('sales-filter-clear').boundingBox())!
    // Each filter shows its whole text ("All projects"), not cut (the phone's 16 px text, walk F3).
    for (const id of ['sales-filter-project', 'sales-filter-buyer']) {
      const cut = await bar
        .getByTestId(id)
        .getByRole('combobox')
        .evaluate((el) => el.scrollWidth > el.clientWidth)
      expect(cut, `${what}: ${id} text not cut`).toBe(false)
    }
    expect(Math.abs(project.height - buyer.height), `${what}: one control height`).toBeLessThan(1)
    expect(Math.abs(project.height - clear.height), `${what}: Clear the same height`).toBeLessThan(
      1,
    )
    if (width >= 1280) {
      expect(Math.abs(project.y - buyer.y), `${what}: filters in one row`).toBeLessThan(1)
      expect(project.width, `${what}: as wide as its content`).toBeLessThan(width / 3)
    }
  }
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/sales')
  await page.getByRole('tab', { name: es ? 'Compradores' : 'Buyers' }).click()
  await expect(page.getByTestId('buyers-list')).toBeVisible()
  // The buyers tab scrolls inside the filled page.
  const list = page.getByTestId('buyers-scroll')
  expect(await list.evaluate((el) => el.scrollHeight > el.clientHeight)).toBe(true)
  // Re-walk G1 with data, at a desktop and a phone width.
  for (const [width, height] of [
    [1440, 900],
    [375, 812],
  ] as const) {
    await page.setViewportSize({ width, height })
    await page.goto('/sales')
    await expect(page.getByTestId('sales-col-sent').getByTestId('pitch-card').first()).toBeVisible()
    await addButtons(
      page,
      info,
      width,
      'data',
      [/\d+ pitches/, es ? /\d+ compradores/ : /\d+ buyers/, /\d+ showcases?/],
      es,
    )
  }
  await checks.assertClean()
})
