// CH-001 part 5: the project page with tabs (DESIGN-SYSTEM.md §11; plan docs/reviews/CH-001-part5-plan.md).
// Named slate-tabs so it runs after the specs that count the seeded member's notifications and the
// owner's projects (specs share seeded people; it adds the member to a project and makes projects).
// The owner: the address (?tab=, replaced; Back leaves the page), the tab list by keyboard, every tab
// checked with axe (desktop in English, phone in Spanish), nothing typed lost on switching tabs (C2),
// no stale tab (C1: a pre-production cost shows in Budget when it is opened again; a budget line a
// confirmed Sícala card added shows when Budget is opened next). Then each audience (owner, member,
// external, read partner, edit partner): each tab it has opens and holds its sections; each tab it
// does not have is absent; a stale ?tab= of a hidden tab opens Overview.
// CH-001 Pedram's look (2026-11-25): the page fills the width (W1), the tab row draws no scrollbar
// and fades where it cuts a tab (W2), the checklist is an accordion (W3), Share is the one primary
// button (F1), and on a phone no action covers the bell (F3, TD-073).
import type { Browser, Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  guard,
  openSidebar,
  openTab,
  readRun,
  secondPerson,
  shot,
  shotOf,
  signInByCode,
  test,
} from './support'

const ALL = [
  'overview',
  'people',
  'documents',
  'budget',
  'talent',
  'prepro',
  'production',
  'post',
  'delivery',
  'distribution',
  // CH-007 F6: Greenlight is no longer a tab (a button in the header tools, its own page).
  // CH-010 T3c (DESIGN-SYSTEM §12, 2026-12-01): Tasks, at the end, for the company's own people.
  'tasks',
]

/** Each tab's sections, by today's data-test (plan §1). */
const SECTIONS: Record<string, string[]> = {
  overview: ['one-pager', 'project-details', 'checklist', 'links'],
  people: ['project-people'],
  documents: ['project-documents'],
  budget: ['budget'],
  talent: ['shortlist'],
  prepro: ['prepro'],
  production: ['project-documents-production'],
  post: ['media-post'],
  delivery: ['media-delivery'],
  distribution: ['distribution'],
  tasks: ['project-tasks'],
}

/** How far the project page's tab row overflows (scrollWidth minus clientWidth), in pixels. */
async function rowOverflow(page: Page): Promise<number> {
  return page
    .locator('[role="tablist"]')
    .first()
    .evaluate((el) => el.scrollWidth - el.clientWidth)
}

/** The widest tab of the project page's tab row, in pixels. */
async function widestTab(page: Page): Promise<number> {
  return page
    .locator('[role="tablist"]')
    .first()
    .evaluate((el) =>
      Math.max(...[...el.querySelectorAll<HTMLElement>('[role="tab"]')].map((t) => t.offsetWidth)),
    )
}

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  if (await page.getByTestId('menu-button').isVisible()) await page.keyboard.press('Escape')
}

/** A call to the API with this browser's own sign-in and company (setup only). */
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

async function newProject(page: Page, title: string): Promise<string> {
  const created = await api(page, 'POST', '/projects', {
    title,
    format: { code: 'film' },
    logline: 'A lighthouse keeper refuses to leave.',
    concept: 'One winter, one light.',
  })
  expect(created.status).toBe(201)
  return (created.data as { data: { id: string } }).data.id
}

/** The tabs shown, in order. */
async function tabsOf(page: Page): Promise<string[]> {
  const ids = await page
    .getByRole('tablist')
    .getByRole('tab')
    .evaluateAll((tabs) => tabs.map((t) => t.getAttribute('data-test') ?? ''))
  return ids.map((id) => id.replace(/^tab-/, ''))
}

/** Every tab this audience has opens and holds its sections; the others are absent. */
async function expectAudience(page: Page, expected: string[], what: string): Promise<void> {
  await expect(page.getByTestId('project-header')).toBeVisible()
  expect(await tabsOf(page), `${what}: the tabs`).toEqual(expected)
  for (const tab of ALL.filter((t) => !expected.includes(t))) {
    await expect(page.getByTestId(`tab-${tab}`), `${what}: no ${tab} tab`).toHaveCount(0)
  }
  for (const tab of expected) {
    await openTab(page, tab)
    for (const section of SECTIONS[tab]!) {
      await expect(
        page.getByTestId(`panel-${tab}`).getByTestId(section).first(),
        `${what}: ${section} in ${tab}`,
      ).toBeVisible()
    }
  }
  await openTab(page, 'overview')
}

test('the project page: the address, the keyboard, every tab with axe, nothing typed lost, no stale tab (C1, C2, C3)', async ({
  page,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const phone = info.project.name === 'phone'
  const checks = guard(page)
  await intoAcme(page, es)
  const id = await newProject(page, `Tabs ${info.project.name} ${run.id}`)
  expect((await api(page, 'POST', `/projects/${id}/budget/standard`)).status).toBeLessThan(300)
  const url = `/projects/${id}`

  // The address: ?tab=budget opens Budget; a click replaces the address; Back leaves the page.
  // The board first, then at once the project's Budget tab by its address (CH-002: leaving a page
  // while its sign-in check is in flight no longer signs out, so no wait for the board).
  await page.goto('/slate')
  await page.goto(`${url}?tab=budget`)
  await expect(page.getByTestId('tab-budget')).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByTestId('budget')).toBeVisible()
  await openTab(page, 'documents')
  await openTab(page, 'people')
  await openTab(page, 'overview')
  await page.goBack()
  await expect(page).toHaveURL(/\/slate$/)
  await page.goto(url)
  await expect(page.getByTestId('tab-overview')).toHaveAttribute('aria-selected', 'true')
  // A name that is no tab opens Overview, with no error.
  await page.goto(`${url}?tab=nonsense`)
  await expect(page.getByTestId('tab-overview')).toHaveAttribute('aria-selected', 'true')
  await expect(page).toHaveURL(new RegExp(`/projects/${id}$`))

  // A real tab list: each panel is labelled by its tab; arrows, Home and End move and open.
  const tablist = page.getByRole('tablist')
  await expect(tablist).toHaveAccessibleName(es ? 'Secciones del proyecto' : 'Project sections')
  const overviewTab = page.getByTestId('tab-overview')
  const overviewPanel = page.getByTestId('panel-overview')
  await expect(overviewPanel).toHaveAttribute('role', 'tabpanel')
  await expect(overviewPanel).toHaveAttribute(
    'aria-labelledby',
    (await overviewTab.getAttribute('id'))!,
  )
  await overviewTab.focus()
  await page.keyboard.press('ArrowRight')
  await expect(page.getByTestId('tab-people')).toBeFocused()
  await expect(page.getByTestId('tab-people')).toHaveAttribute('aria-selected', 'true')
  await expect(page).toHaveURL(/[?&]tab=people/)
  await page.keyboard.press('End')
  // CH-010: Tasks is the last tab.
  await expect(page.getByTestId('tab-tasks')).toBeFocused()
  await expect(page.getByTestId('tab-tasks')).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByTestId('tab-greenlight')).toHaveCount(0)
  await page.keyboard.press('Home')
  await expect(overviewTab).toBeFocused()
  await expect(overviewTab).toHaveAttribute('aria-selected', 'true')

  // Every tab, with axe; the header card and the tab row at the top of each.
  for (const tab of ALL) {
    await openTab(page, tab)
    for (const section of SECTIONS[tab]!) {
      await expect(page.getByTestId(`panel-${tab}`).getByTestId(section).first()).toBeVisible()
    }
    await expectAccessible(page)
    // Never sideways on the page (the tab row scrolls inside itself on a phone).
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
      `${tab}: no page sideways scroll`,
    ).toBe(true)
    await shot(page, info, `96-project-tab-${tab}`)
  }
  if (phone) {
    // The open tab is kept in view in the row, which scrolls sideways inside itself.
    const row = await tablist.boundingBox()
    const last = await page.getByTestId('tab-distribution').boundingBox()
    expect(last!.x + last!.width, 'the open tab in view').toBeLessThanOrEqual(
      row!.x + row!.width + 1,
    )
    expect(
      await tablist.evaluate((el) => el.scrollWidth > el.clientWidth),
      'the tab row scrolls sideways on a phone',
    ).toBe(true)
    // Overview's right panel is under the main column.
    await openTab(page, 'overview')
    const main = await page.getByTestId('project-hook').boundingBox()
    const details = await page.getByTestId('project-internal').boundingBox()
    expect(details!.y, 'Details under the main column').toBeGreaterThan(main!.y + main!.height)
  } else {
    // Desktop: Details beside the main column.
    await openTab(page, 'overview')
    const main = await page.getByTestId('project-hook').boundingBox()
    const details = await page.getByTestId('project-internal').boundingBox()
    expect(details!.x, 'Details beside the main column').toBeGreaterThan(main!.x + main!.width)
  }

  // C2: an unsent comment and a half-filled add form survive switching tabs.
  await openTab(page, 'overview')
  await page.getByTestId('comment-body').fill('A draft, not sent.')
  await openTab(page, 'distribution')
  await page.getByTestId('distribution-new-name').fill('Half filled')
  await openTab(page, 'people')
  await openTab(page, 'overview')
  await expect(page.getByTestId('comment-body')).toHaveValue('A draft, not sent.')
  await openTab(page, 'distribution')
  await expect(page.getByTestId('distribution-new-name')).toHaveValue('Half filled')

  // C1: a pre-production cost added on its tab shows in Budget when Budget is opened again (no
  // reload; Budget was opened before, so this is its second load).
  await openTab(page, 'budget')
  await openTab(page, 'prepro')
  const castList = page.getByTestId('prepro').getByTestId('prepro-form-cast')
  await castList.getByTestId('prepro-new-name').fill('Ana Torres')
  await castList.getByTestId('prepro-new-cost').fill('1000')
  await castList.getByTestId('prepro-add').click()
  await expect(page.getByTestId('prepro').getByTestId('prepro-item')).toHaveCount(1)
  await openTab(page, 'budget')
  await expect(page.getByTestId('budget-linked').first()).toContainText(/1[.,]?000[.,]00/)
  await checks.assertClean()
})

/** The tab row: no scrollbar drawn (no height taken by one), and where it is cut. */
/**
 * The tab row once its scroll has settled (CH-005, ruling Option 1): the cut the app shows
 * (`data-cut`), and the cut the row's own scroll position calls for, worked out here from
 * scrollLeft, clientWidth and scrollWidth (1 px tolerance), not from anything the app computes.
 * Settled: scrollLeft unchanged over three animation frames (at most two seconds).
 */
async function settledCut(
  page: Page,
): Promise<{ shown: string; byScroll: string; left: number; room: number }> {
  return page.getByRole('tablist').evaluate(async (el: HTMLElement) => {
    let last = Number.NaN
    let steady = 0
    for (let frame = 0; frame < 120 && steady < 3; frame++) {
      await new Promise((done) => requestAnimationFrame(() => done(null)))
      const now = Math.abs(el.scrollLeft)
      steady = Math.abs(now - last) < 0.5 ? steady + 1 : 0
      last = now
    }
    const room = el.scrollWidth - el.clientWidth
    const left = Math.abs(el.scrollLeft)
    const byScroll = room <= 1 ? 'none' : left <= 1 ? 'end' : left >= room - 1 ? 'start' : 'both'
    return { shown: el.getAttribute('data-cut') ?? '', byScroll, left, room }
  })
}

async function tabRow(
  page: Page,
): Promise<{ cut: string; overflows: boolean; bar: number; scrollbar: string }> {
  return page.getByRole('tablist').evaluate((el: HTMLElement) => ({
    cut: el.getAttribute('data-cut') ?? '',
    scrollbar: getComputedStyle(el).scrollbarWidth,
    overflows: el.scrollWidth > el.clientWidth + 1,
    // A drawn horizontal scrollbar takes height: the box less its borders less the client area.
    bar:
      el.offsetHeight -
      el.clientHeight -
      parseFloat(getComputedStyle(el).borderTopWidth) -
      parseFloat(getComputedStyle(el).borderBottomWidth),
  }))
}

/**
 * The open tab lies wholly inside the row, clear of the fade at each edge the row is cut at (by its
 * scroll position, as drawn), once the row has settled.
 */
async function expectOpenTabClear(page: Page, what: string): Promise<void> {
  await expect
    .poll(
      () =>
        page.getByRole('tablist').evaluate((row: HTMLElement) => {
          const tab = row
            .querySelector('[role="tab"][data-state="active"]')!
            .getBoundingClientRect()
          const box = row.getBoundingClientRect()
          const fade = parseFloat(getComputedStyle(row).getPropertyValue('--tabs-fade')) || 0
          const room = row.scrollWidth - row.clientWidth
          const start = row.scrollLeft > 1 ? fade : 0
          const end = row.scrollLeft < room - 1 ? fade : 0
          return tab.left >= box.left + start - 1 && tab.right <= box.right - end + 1
        }),
      { message: `${what}: the open tab clear of the fade` },
    )
    .toBe(true)
}

test("Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3)", async ({
  page,
}, info) => {
  // Every tab opened twice at each cut width (CH-005, Option 1): 240 s was tight; 420 s.
  test.setTimeout(420_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const phone = info.project.name === 'phone'
  const checks = guard(page)
  await intoAcme(page, es)
  const id = await newProject(page, `Look ${info.project.name} ${run.id}`)
  await page.goto('/slate')
  await expect(page.getByTestId('board')).toBeVisible()
  await page.goto(`/projects/${id}`)
  await expect(page.getByTestId('project-header')).toBeVisible()

  if (!phone) {
    // F1: Share with client is the page's one primary button; Archive the outlined danger one.
    const actions = page.locator('.pm-page-header__actions')
    await expect(actions.locator('.pm-button--primary')).toHaveCount(1)
    await expect(page.getByTestId('project-share')).toHaveClass(/pm-button--primary/)
    await expect(page.getByTestId('project-archive')).toHaveClass(/pm-button--danger/)
    // Final polish 7: on Overview the comment form's Post is Soft; Share is the page's only filled
    // primary.
    await expect(page.getByTestId('comment-post')).toHaveClass(/pm-button--soft/)
    await expect(page.locator('#content .pm-button--primary:visible')).toHaveCount(0)
    await expect(page.locator('.pm-button--primary:visible')).toHaveCount(1)

    // W1 and W2 at 1920 and at 1280 (the desktop project's own size).
    for (const width of [1920, 1280]) {
      await page.setViewportSize({ width, height: 1080 })
      await openTab(page, 'overview')
      const content = (await page.locator('#content').boundingBox())!
      const header = (await page.getByTestId('project-header').boundingBox())!
      // W1: the page fills the content area (no centred max-width column): the header card spans it.
      expect(
        content.x + content.width,
        `${width}: the content reaches the window's right edge`,
      ).toBeGreaterThan(width - 2)
      expect(header.width, `${width}: the header card fills the content`).toBeGreaterThan(
        content.width - 2 * 32 - 2,
      )
      // The right panel stays 360; the main column takes the rest.
      const main = (await page.getByTestId('project-hook').boundingBox())!
      const side = (await page.getByTestId('project-internal').boundingBox())!
      expect(Math.abs(side.width - 360), `${width}: the right panel 360`).toBeLessThanOrEqual(1)
      expect(side.x + side.width, `${width}: the panel at the right edge`).toBeGreaterThan(
        header.x + header.width - 2,
      )
      expect(main.width, `${width}: the main column grows`).toBeGreaterThan(
        header.width - 360 - 24 - 2,
      )
      // Paragraphs keep a readable line length inside their cards.
      expect(
        await page
          .locator('.overview__text')
          .first()
          .evaluate((el) => getComputedStyle(el).maxWidth),
        `${width}: a paragraph's line length`,
      ).not.toBe('none')
      // W2: never a scrollbar on the tab row.
      const row = await tabRow(page)
      expect(row.bar, `${width}: no scrollbar drawn`).toBe(0)
      expect(row.scrollbar, `${width}: the row hides its scrollbar`).toBe('none')
      if (width === 1920) {
        expect(row.overflows, '1920: all tabs fit').toBe(false)
        expect(row.cut, '1920: nothing cut, no fade').toBe('none')
      } else if (row.overflows) {
        // Cut: the fade is at the cut edge, and the open tab is kept clear of it.
        expect(row.cut, `${width}: Overview open, cut at the end`).toBe('end')
        // Every tab, opened from Overview, naming no tab (CH-005, ruling Option 1): the cut shown
        // matches the row's real scroll position; the open tab is clear of the fade; the last tab
        // in ALL leaves the row at its end; at least one leaves it cut at both ends.
        const cuts: Record<string, string> = {}
        for (const tab of ALL) {
          await openTab(page, 'overview')
          await expect
            .poll(async () => (await settledCut(page)).byScroll, {
              message: `${width}: back on Overview, the row at its start`,
            })
            .toBe('end')
          await openTab(page, tab)
          await expect
            .poll(
              async () => {
                const seen = await settledCut(page)
                return seen.shown === seen.byScroll
                  ? 'match'
                  : `shown ${seen.shown}, scroll ${seen.byScroll} (${seen.left} of ${seen.room})`
              },
              { message: `${width} ${tab}: the cut shown matches the scroll position` },
            )
            .toBe('match')
          cuts[tab] = (await settledCut(page)).byScroll
          await expectOpenTabClear(page, `${width} ${tab}`)
        }
        const last = ALL[ALL.length - 1]!
        expect(cuts[last], `${width}: the last tab (${last}) leaves the row at its end`).toBe(
          'start',
        )
        // CH-007 F6 took the Greenlight tab out (ten tabs overflowed the row at 1280 by less than a
        // tab, so no open tab left it cut at both ends); CH-010 adds Tasks (eleven again). The check
        // stands wherever the row overflows by more than its widest tab.
        if ((await rowOverflow(page)) > (await widestTab(page)))
          expect(
            Object.values(cuts),
            `${width}: some tab leaves the row cut at both ends`,
          ).toContain('both')
        await openTab(page, 'overview')
      } else expect(row.cut, `${width}: nothing cut`).toBe('none')
      for (const tab of ALL) {
        await openTab(page, tab)
        if (width === 1920) await shot(page, info, `98-look-1920-tab-${tab}`)
      }
      await openTab(page, 'overview')
    }
    // W1: another page fills the width too; a form page keeps its readable width.
    await page.setViewportSize({ width: 1920, height: 1080 })
    await page.goto('/notifications')
    const list = (await page.locator('#content').boundingBox())!
    expect(list.width, 'the notifications page fills').toBeGreaterThan(1920 - 280 - 2)
    await page.goto(`/projects/${id}/edit`)
    await expect(page.getByTestId('edit-form')).toBeVisible()
    expect(
      await page.locator('#content').evaluate((el) => getComputedStyle(el).maxWidth),
      'the Edit page keeps its readable width',
    ).toBe('1120px')
    await page.setViewportSize({ width: 1280, height: 800 })
    await page.goto(`/projects/${id}`)
    await expect(page.getByTestId('project-header')).toBeVisible()
  } else {
    // F3 (TD-073, Pedram: A): Back, Edit, Share and Archive icon-only, each with its name (and its
    // tooltip); none covers the bell, and none leaves the screen.
    for (const [test, name] of [
      ['project-back', es ? 'tablero' : 'board'],
      ['project-edit', es ? 'Editar' : 'Edit'],
      ['project-share', es ? 'Compartir con cliente' : 'Share with client'],
      ['project-archive', es ? 'Archivar' : 'Archive'],
    ] as const) {
      const button = page.getByTestId(test)
      await expect(button, test).toBeVisible()
      await expect(button, `${test}: icon only`).toHaveClass(/pm-button--icon-only/)
      await expect(button, `${test}: its name`).toHaveAccessibleName(new RegExp(name, 'i'))
      await expect(button, `${test}: its tooltip`).toHaveAttribute('title', new RegExp(name, 'i'))
    }
    const bell = (await page.getByTestId('notification-bell').boundingBox())!
    for (const test of ['project-back', 'project-edit', 'project-share', 'project-archive']) {
      const box = (await page.getByTestId(test).boundingBox())!
      const overlaps =
        box.x < bell.x + bell.width &&
        box.x + box.width > bell.x &&
        box.y < bell.y + bell.height &&
        box.y + box.height > bell.y
      expect(overlaps, `${test} does not cover the bell`).toBe(false)
      expect(box.x + box.width, `${test} on screen`).toBeLessThanOrEqual(375)
    }
    await expect(page.getByTestId('notification-bell')).toBeVisible()
    await page.getByTestId('notification-bell').click({ trial: true })
    await shotOf(page.locator('.shell__header'), info, '98-look-phone-top-bar')
    // Final polish 10: the stage bar is cut on a phone and fades at its cut edge as the tab row
    // does, with no scrollbar.
    const stages = page.getByTestId('project-stage-bar')
    await expect(stages).toHaveAttribute('data-cut', 'end')
    expect(
      await stages.evaluate((el) => getComputedStyle(el).scrollbarWidth),
      'phone: the stage bar hides its scrollbar',
    ).toBe('none')
    expect(
      await stages.evaluate((el) => getComputedStyle(el).maskImage),
      'phone: the stage bar fades at its end',
    ).toContain('gradient')
    await stages.evaluate((el) => {
      el.scrollLeft = el.scrollWidth
    })
    await expect(stages).toHaveAttribute('data-cut', 'start')
    await stages.evaluate((el) => {
      el.scrollLeft = 0
    })
    await shotOf(page.getByTestId('project-header'), info, '98-look-phone-stage-bar')
    // W2 on a phone: the row is cut, faded, no scrollbar, the open tab clear of the fade.
    const row = await tabRow(page)
    expect(row.bar, 'phone: no scrollbar drawn').toBe(0)
    expect(row.scrollbar, 'phone: the row hides its scrollbar').toBe('none')
    expect(row.overflows, 'phone: the row is cut').toBe(true)
    expect(row.cut, 'phone: cut at the end').toBe('end')
    await openTab(page, 'delivery')
    await expect
      .poll(async () => (await tabRow(page)).cut, { message: 'phone: cut at both ends' })
      .toMatch(/^(both|start)$/)
    await expectOpenTabClear(page, 'phone Delivery')
    await openTab(page, 'overview')
  }

  // W3: the checklist as an accordion. A new project is an Idea: Development is open, the rest
  // closed; each phase a button with its count; the choice kept across tabs; every item reachable.
  const PHASES = [
    'development',
    'financing',
    'preproduction',
    'production',
    'postproduction',
    'delivery',
  ]
  const checklist = page.getByTestId('checklist')
  const toggle = (phase: string) => checklist.getByTestId(`check-phase-toggle-${phase}`)
  await expect(toggle('development')).toHaveAttribute('aria-expanded', 'true')
  for (const phase of PHASES.slice(1)) {
    await expect(toggle(phase), phase).toHaveAttribute('aria-expanded', 'false')
  }
  await expect(page.getByTestId('check-dev_deck')).toBeVisible()
  await expect(page.getByTestId('check-fin_topsheet')).toBeHidden()
  await expect(toggle('development')).toHaveAccessibleName(
    new RegExp(es ? 'Desarrollo.*0 de 5 hechos' : 'Development.*0 of 5 done'),
  )
  await shotOf(checklist, info, '98-look-checklist-default')
  // Ticking is unchanged; the phase's count and the total follow.
  await page.getByTestId('check-dev_deck').check()
  await expect(toggle('development')).toContainText('1/5')
  await expect(page.getByTestId('checklist-progress')).toContainText('1/27')
  // By keyboard: Financing opens with Enter, Development closes with Space.
  await toggle('financing').focus()
  await page.keyboard.press('Enter')
  await expect(toggle('financing')).toHaveAttribute('aria-expanded', 'true')
  await expect(page.getByTestId('check-fin_topsheet')).toBeVisible()
  await toggle('development').focus()
  await page.keyboard.press('Space')
  await expect(toggle('development')).toHaveAttribute('aria-expanded', 'false')
  await expect(page.getByTestId('check-dev_deck')).toBeHidden()
  await expectAccessible(page)
  // Kept across tabs while the person stays on the project.
  await openTab(page, 'budget')
  await openTab(page, 'overview')
  await expect(toggle('financing')).toHaveAttribute('aria-expanded', 'true')
  await expect(toggle('development')).toHaveAttribute('aria-expanded', 'false')
  // Every item is reachable: all phases open, 27 boxes visible.
  for (const phase of PHASES) {
    if ((await toggle(phase).getAttribute('aria-expanded')) !== 'true') await toggle(phase).click()
  }
  await expect(checklist.locator('input[type="checkbox"]:visible')).toHaveCount(27)
  await toggle('development').click()
  for (const phase of PHASES.slice(2)) await toggle(phase).click()
  await shotOf(checklist, info, '98-look-checklist-one-open')
  // The other tabs on a phone, for the screenshots.
  if (phone) for (const tab of ALL) await openTab(page, tab)
  await checks.assertClean()
})

test('C1: a budget line added by a confirmed Sícala card shows when Budget is opened next', async ({
  page,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'One pass; the phone runs the tabs test above.')
  test.setTimeout(180_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const checks = guard(page)
  await intoAcme(page, es)
  const id = await newProject(page, `Sícala line ${run.id}`)
  expect((await api(page, 'POST', `/projects/${id}/budget/standard`)).status).toBeLessThan(300)
  await page.goto(`/projects/${id}?tab=budget`)
  await expect(page.getByTestId('budget-category')).toHaveCount(11)
  await expect(page.getByTestId('budget-item')).toHaveCount(0)

  const panel = page.getByTestId('sicala-panel')
  await page.getByTestId('sicala-launcher').click()
  await expect(panel).toBeVisible()
  const input = panel.getByTestId('sicala-input')
  // The department by its name as the budget shows it (the server names it in the person's language).
  const budget = await api(page, 'GET', `/projects/${id}/budget`)
  const department = (budget.data as { data: { categories: { name: string }[] } }).data
    .categories[0]!.name
  await input.fill(`Add a budget line Lead to ${id} in ${department}`)
  await input.press('Enter')
  const card = panel.getByTestId('proposal-add_budget_line').last()
  await card.getByTestId('proposal-confirm').click()
  await expect(card.getByTestId('proposal-outcome')).toHaveText(es ? 'Hecho' : 'Done')

  await openTab(page, 'overview')
  await openTab(page, 'budget')
  await expect(page.getByTestId('budget-item')).toHaveCount(1)
  await expect(page.getByTestId('budget-item')).toContainText('Lead')
  await checks.assertClean()
})

async function signedIn(browser: Browser, info: Parameters<typeof secondPerson>[1], email: string) {
  const context = await secondPerson(browser, info)
  const page = await context.newPage()
  await page.goto('/')
  await signInByCode(page, email, 'en')
  await expect(page.getByTestId('greeting')).toBeVisible()
  return { context, page }
}

test('each audience reaches everything it sees today, behind its tabs (Rule 0, plan §1–§2)', async ({
  page,
  browser,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'One audience pass, on desktop.')
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const { member, external } = run.people![project]!
  const partner = run.partners![project]!
  const checks = guard(page)
  await intoAcme(page, String(info.project.metadata.locale) === 'es')

  // Two projects: the external and the member on one (A, Gamma reads it), Gamma edits the other (B).
  const a = await newProject(page, `Audience A ${run.id}`)
  const b = await newProject(page, `Audience B ${run.id}`)
  const members = await api(page, 'GET', '/company/members?limit=100')
  const membershipOf = (email: string) =>
    (members.data as { data: { id: string; user: { email: string } }[] }).data.find(
      (m) => m.user.email === email,
    )!.id
  for (const email of [member.email, external.email]) {
    expect(
      (await api(page, 'POST', `/projects/${a}/people`, { membershipId: membershipOf(email) }))
        .status,
    ).toBeLessThan(300)
  }

  // The owner: every tab.
  await page.goto(`/projects/${a}`)
  await expectAudience(page, ALL, 'owner')
  await shotOf(page.getByTestId('project-header'), info, '97-audience-owner-header')

  // The member: every tab; no Partners section, no Share or Archive.
  const m = await signedIn(browser, info, member.email)
  const memberChecks = guard(m.page)
  await m.page.goto(`/projects/${a}`)
  await expectAudience(m.page, ALL, 'member')
  await openTab(m.page, 'people')
  await expect(m.page.getByTestId('project-partners')).toHaveCount(0)
  await openTab(m.page, 'overview')
  await expect(m.page.getByTestId('project-notes')).toBeVisible()
  await expect(m.page.getByTestId('comments')).toBeVisible()
  await expectAccessible(m.page)
  await shot(m.page, info, '97-audience-member-overview')
  await memberChecks.assertClean()
  await m.context.close()

  // The external: no Budget, Talent, Post, Delivery or Distribution; a stale ?tab=budget opens
  // Overview; no budget tier, notes or comments on Overview.
  const x = await signedIn(browser, info, external.email)
  const externalChecks = guard(x.page)
  await x.page.goto(`/projects/${a}?tab=budget`)
  await expect(x.page.getByTestId('tab-overview')).toHaveAttribute('aria-selected', 'true')
  await expect(x.page).toHaveURL(new RegExp(`/projects/${a}$`))
  await expect(x.page.getByTestId('project-external')).toBeVisible()
  await expectAudience(
    x.page,
    ['overview', 'people', 'documents', 'prepro', 'production'],
    'external',
  )
  await expect(x.page.getByTestId('detail-budget')).toHaveCount(0)
  // W3: a read-only audience opens and closes the checklist's phases but ticks nothing.
  const phaseToggle = x.page.getByTestId('check-phase-toggle-financing')
  await phaseToggle.click()
  await expect(phaseToggle).toHaveAttribute('aria-expanded', 'true')
  await expect(x.page.getByTestId('check-fin_topsheet')).toBeVisible()
  await expect(x.page.getByTestId('check-fin_topsheet')).toBeDisabled()
  await phaseToggle.click()
  await expect(phaseToggle).toHaveAttribute('aria-expanded', 'false')
  await expect(x.page.getByTestId('check-dev_deck')).toBeDisabled()
  await expect(x.page.getByTestId('project-notes')).toHaveCount(0)
  await expect(x.page.getByTestId('comments')).toHaveCount(0)
  await expectAccessible(x.page)
  await shot(x.page, info, '97-audience-external-overview')
  await externalChecks.assertClean()
  await x.context.close()

  // Gamma: read on A, edit on B (by code).
  const g = await signedIn(browser, info, partner.email)
  const partnerChecks = guard(g.page)
  for (const [projectId, access] of [
    [a, 'read'],
    [b, 'edit'],
  ] as const) {
    const code = (
      (await api(g.page, 'POST', '/company/partner-code')).data as { data: { code: string } }
    ).data.code
    expect(
      (await api(page, 'POST', `/projects/${projectId}/partners`, { code, access })).status,
    ).toBe(201)
    const invitations = await api(g.page, 'GET', '/company/partner-invitations')
    const invitation = (
      invitations.data as { data: { id: string; projectId?: string; projectTitle: string }[] }
    ).data.find((i) => i.projectTitle === `Audience ${projectId === a ? 'A' : 'B'} ${run.id}`)
    expect(
      (await api(g.page, 'POST', `/company/partner-invitations/${invitation!.id}/accept`)).status,
    ).toBeLessThan(300)
  }
  // CH-010: no Tasks tab on a project shared with this company (T7).
  const PARTNER = ALL.filter((t) => t !== 'distribution' && t !== 'greenlight' && t !== 'tasks')
  // The read partner: every tab but Distribution and Tasks; the shared-project panel on People.
  await g.page.goto(`/projects/${a}`)
  await expectAudience(g.page, PARTNER, 'read partner')
  await openTab(g.page, 'people')
  await expect(g.page.getByTestId('shared-project')).toBeVisible()
  await openTab(g.page, 'overview')
  await expect(g.page.getByTestId('detail-budget')).toBeVisible()
  await expect(g.page.getByTestId('comments')).toHaveCount(0)
  await expectAccessible(g.page)
  await shot(g.page, info, '97-audience-read-partner-overview')
  // The edit partner: the same tabs; comments on Overview.
  await g.page.goto(`/projects/${b}`)
  await expectAudience(g.page, PARTNER, 'edit partner')
  await openTab(g.page, 'people')
  await expect(g.page.getByTestId('shared-project')).toBeVisible()
  await openTab(g.page, 'overview')
  await expect(g.page.getByTestId('comments')).toBeVisible()
  await expectAccessible(g.page)
  await shot(g.page, info, '97-audience-edit-partner-overview')
  await partnerChecks.assertClean()
  await g.context.close()
  await checks.assertClean()
})
