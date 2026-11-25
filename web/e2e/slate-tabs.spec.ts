// CH-001 part 5: the project page with tabs (DESIGN-SYSTEM.md §11; plan docs/reviews/CH-001-part5-plan.md).
// Named slate-tabs so it runs after the specs that count the seeded member's notifications and the
// owner's projects (specs share seeded people; it adds the member to a project and makes projects).
// The owner: the address (?tab=, replaced; Back leaves the page), the tab list by keyboard, every tab
// checked with axe (desktop in English, phone in Spanish), nothing typed lost on switching tabs (C2),
// no stale tab (C1: a pre-production cost shows in Budget when it is opened again; a budget line a
// confirmed Sícala card added shows when Budget is opened next). Then each audience (owner, member,
// external, read partner, edit partner): each tab it has opens and holds its sections; each tab it
// does not have is absent; a stale ?tab= of a hidden tab opens Overview.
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
  // The board first, loaded (leaving a page while its sign-in check is in flight drops the sign-in:
  // TD-074), then the project's Budget tab by its address.
  await page.goto('/slate')
  await expect(page.getByTestId('board')).toBeVisible()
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
  await expect(page.getByTestId('tab-distribution')).toBeFocused()
  await expect(page.getByTestId('tab-distribution')).toHaveAttribute('aria-selected', 'true')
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
  const PARTNER = ALL.filter((t) => t !== 'distribution')
  // The read partner: every tab but Distribution; the shared-project panel on People.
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
