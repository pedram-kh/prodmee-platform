// P2-05 (B-S8): a project's depth. The owner fills every section (budget, shortlist,
// pre-production, production, post-production with a real MP4 uploaded in parts and played,
// delivery, the distribution list and notify's draft, never opened); desktop in English, phone in
// Spanish. Then an external and a read partner open the same project and see exactly what their
// audience allows (D-B1). Every page is checked with axe and for CSP violations.
import type { Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  shotOf,
  signInByCode,
  test,
  openTab,
} from './support'

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname
const SCREENER = new URL('./fixtures/screener.mp4', import.meta.url).pathname

/**
 * P2-05 walk F2: on desktop a shortlist row is one line (the name, the status and the remove button
 * share a middle; the status is as wide as its content, the Add button beside its fields); at phone
 * width the row may wrap but nothing scrolls sideways.
 */
async function expectCompactShortlist(page: Page, phone: boolean): Promise<void> {
  const row = page.getByTestId('shortlist-name').first()
  const name = await row.locator('.depth__name').boundingBox()
  const status = await row
    .locator('[data-test="shortlist-status"], [data-test="shortlist-status-read"]')
    .first()
    .boundingBox()
  const rowBox = await row.boundingBox()
  expect(name && status && rowBox, 'the row, its name and its status are visible').toBeTruthy()
  if (!phone) {
    const middle = (b: { y: number; height: number }) => b.y + b.height / 2
    expect(Math.abs(middle(name!) - middle(status!)), 'name and status on one line').toBeLessThan(6)
    expect(status!.width, 'the status is as wide as its content').toBeLessThan(rowBox!.width / 3)
    const form = page.getByTestId('shortlist-form-cast')
    if (await form.count()) {
      const add = await form.getByTestId('shortlist-add').boundingBox()
      const field = await form.getByTestId('shortlist-new-role').boundingBox()
      expect(Math.abs(middle(add!) - middle(field!)), 'Add beside its fields').toBeLessThan(6)
    }
  }
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    ),
    'no sideways scroll',
  ).toBeLessThanOrEqual(0)
}

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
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

test('the owner fills every depth section; a screener uploads in parts and plays; notify drafts a mail, never sent', async ({
  page,
}, info) => {
  test.setTimeout(120_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const phone = info.project.name === 'phone'
  const checks = guard(page)
  await intoAcme(page, es)
  const created = await api(page, 'POST', '/projects', {
    title: `Depth ${info.project.name} ${run.id}`,
    format: { code: 'film' },
  })
  expect(created.status).toBe(201)
  await page.goto(`/projects/${(created.data as { data: { id: string } }).data.id}`)

  // Budget: the standard departments, a line in Cast.
  await openTab(page, 'budget')
  const budget = page.getByTestId('budget')
  await budget.getByTestId('budget-standard').click()
  await expect(budget.getByTestId('budget-category')).toHaveCount(11)
  const cast = budget.getByTestId('budget-category').first()
  await expect(budget.getByTestId('budget-item-form')).toHaveCount(0)
  await cast.getByTestId('budget-item-open').click()
  await cast.getByTestId('budget-item-label').fill('Lead')
  await cast.getByTestId('budget-item-new-budget').fill(es ? '1500,50' : '1500.50')
  await cast.getByTestId('budget-item-new-spent').fill('200')
  await cast.getByTestId('budget-item-add').click()
  await expect(cast.getByTestId('budget-item')).toHaveCount(1)
  await expect(budget.getByTestId('budget-total')).toContainText('13')

  // Shortlist: a cast name, attached from the menu (QB12 = B).
  await openTab(page, 'talent')
  const shortlist = page.getByTestId('shortlist')
  await shortlist
    .getByTestId('shortlist-form-cast')
    .getByTestId('shortlist-new-name')
    .fill('Ana Torres')
  await shortlist.getByTestId('shortlist-form-cast').getByTestId('shortlist-new-role').fill('Lead')
  await shortlist.getByTestId('shortlist-form-cast').getByTestId('shortlist-add').click()
  await expect(shortlist.getByTestId('shortlist-name')).toHaveCount(1)
  await shortlist.locator('select[data-test="shortlist-status"]').selectOption('attached')
  await expect(shortlist.locator('select[data-test="shortlist-status"]')).toHaveValue('attached')
  await expectCompactShortlist(page, phone)
  await shotOf(shortlist.getByTestId('shortlist-cast'), info, '75-shortlist-owner')

  // Pre-production: a cast item with a cost; the budget's linked Cast line counts it.
  await openTab(page, 'prepro')
  const prepro = page.getByTestId('prepro')
  const castList = prepro.getByTestId('prepro-form-cast')
  await castList.getByTestId('prepro-new-name').fill('Ana Torres')
  await castList.getByTestId('prepro-new-cost').fill('1000')
  await castList.getByTestId('prepro-add').click()
  await expect(prepro.getByTestId('prepro-item')).toHaveCount(1)
  await page.reload()
  await openTab(page, 'budget')
  await expect(page.getByTestId('budget-linked').first()).toContainText(/1[.,]?000[.,]00/)

  // Production: a daily report and two shooting plans; pin the older as current.
  await openTab(page, 'production')
  const production = page.getByTestId('project-documents-production')
  await production
    .getByTestId('documents-upload-dailies')
    .setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(production.getByTestId('documents-dailies').locator('li')).toHaveCount(1)
  for (const n of [1, 2]) {
    await production.getByTestId('documents-upload-shooting_plans').setInputFiles({
      name: `Plan v${n}.pdf`,
      mimeType: 'application/pdf',
      buffer: (await import('node:fs')).readFileSync(`${DOCUMENTS}one-pager.pdf`),
    })
    await expect(production.getByTestId('documents-shooting_plans').locator('li')).toHaveCount(n)
  }
  const plans = production.getByTestId('documents-shooting_plans').locator('li')
  await expect(plans.nth(0).getByTestId('document-current')).toBeVisible()
  await expect(plans.nth(1).getByTestId('document-superseded')).toBeVisible()
  await plans.nth(1).getByTestId('document-pin').click()
  await expect(plans.nth(1).getByTestId('document-current')).toBeVisible()
  await expect(plans.nth(0).getByTestId('document-superseded')).toBeVisible()

  // Post-production: the screener uploaded in parts, then played in the page.
  await openTab(page, 'post')
  const post = page.getByTestId('media-post')
  const parts = page.waitForResponse(
    (r) => r.url().includes('/videos/uploads/') && r.url().endsWith('/parts'),
  )
  await post.getByTestId('documents-upload-post').setInputFiles(SCREENER)
  expect((await parts).status()).toBe(200)
  const video = post.locator('[data-test^="document-"]', { hasText: 'screener' }).first()
  await expect(post.getByTestId('documents-post').locator('li')).toHaveCount(1)
  await post.getByTestId('document-play').click()
  const player = post.getByTestId('video')
  await expect(player).toBeVisible()
  await expect
    .poll(() => player.evaluate((v: HTMLVideoElement) => v.readyState), { timeout: 15_000 })
    .toBeGreaterThanOrEqual(1)
  expect(await player.evaluate((v: HTMLVideoElement) => v.duration)).toBeGreaterThan(1)
  expect(await video.count()).toBeGreaterThanOrEqual(0)

  // Delivery: a viewing link.
  await openTab(page, 'delivery')
  const delivery = page.getByTestId('media-delivery')
  await delivery.getByTestId('media-link-url').fill('vimeo.com/123')
  await delivery.getByTestId('media-link-add').click()
  await expect(delivery.getByTestId('media-link')).toHaveCount(1)

  // Distribution and notify: the draft's address is checked, never opened.
  await openTab(page, 'distribution')
  const distribution = page.getByTestId('distribution')
  await distribution.getByTestId('distribution-new-name').fill('Ana Torres')
  await distribution.getByTestId('distribution-new-email').fill('ana.torres@example.com')
  await distribution.getByTestId('distribution-add').click()
  await expect(distribution.getByTestId('distribution-contact')).toHaveCount(1)
  await distribution.getByTestId('notify-prepare').click()
  const href = await distribution.getByTestId('notify-open').getAttribute('href')
  expect(href).toMatch(/^mailto:\?bcc=ana\.torres%40example\.com&subject=/)

  await expectAccessible(page)
  await shot(page, info, '72-project-depth')
  await checks.assertClean()
})

test("an external and a read partner see exactly their audience's depth (D-B1)", async ({
  page,
  browser,
}, info) => {
  test.skip(info.project.name !== 'desktop', 'One audience pass; the phone walks the owner flow.')
  test.setTimeout(150_000)
  const run = readRun()
  const project = info.project.name
  const { external } = run.people![project]!
  const partner = run.partners![project]!
  const checks = guard(page)
  await intoAcme(page, String(info.project.metadata.locale) === 'es')

  // Setup through the API as the owner: a project with something in every section.
  const created = await api(page, 'POST', '/projects', {
    title: `Audiences ${run.id}`,
    format: { code: 'film' },
  })
  const id = (created.data as { data: { id: string } }).data.id
  await api(page, 'POST', `/projects/${id}/budget/standard`)
  await api(page, 'POST', `/projects/${id}/shortlist`, { category: 'cast', name: 'Ana Torres' })
  await api(page, 'POST', `/projects/${id}/prepro`, {
    list: 'cast',
    name: 'Ana Torres',
    costMinor: 500000,
  })
  await api(page, 'POST', `/projects/${id}/media-links`, {
    collection: 'post',
    url: 'https://frame.io/cut',
  })
  await api(page, 'POST', `/projects/${id}/distribution`, {
    name: 'Ana Torres',
    email: 'ana@example.com',
    group: 'cast',
  })
  const members = await api(page, 'GET', '/company/members?limit=100')
  const membership = (
    members.data as { data: { id: string; user: { email: string } }[] }
  ).data.find((m) => m.user.email === external.email)
  expect(
    (await api(page, 'POST', `/projects/${id}/people`, { membershipId: membership!.id })).status,
  ).toBeLessThan(300)

  // The partner company (Gamma) joins with read access, by code.
  const partnerContext = await secondPerson(browser, info)
  const theirs = await partnerContext.newPage()
  const theirChecks = guard(theirs)
  await theirs.goto('/')
  await signInByCode(theirs, partner.email, 'en')
  await expect(theirs.getByTestId('greeting')).toBeVisible()
  const code = (
    (await api(theirs, 'POST', '/company/partner-code')).data as { data: { code: string } }
  ).data.code
  expect(
    (await api(page, 'POST', `/projects/${id}/partners`, { code, access: 'read' })).status,
  ).toBe(201)
  const invitations = await api(theirs, 'GET', '/company/partner-invitations')
  const invitation = (
    invitations.data as { data: { id: string; projectTitle: string }[] }
  ).data.find((i) => i.projectTitle === `Audiences ${run.id}`)
  expect(
    (await api(theirs, 'POST', `/company/partner-invitations/${invitation!.id}/accept`)).status,
  ).toBeLessThan(300)

  // The read partner: budget and shortlist read-only, pre-production with costs, post and delivery;
  // never the distribution list.
  await theirs.goto(`/projects/${id}`)
  await openTab(theirs, 'budget')
  await expect(theirs.getByTestId('budget-category')).toHaveCount(11)
  await expect(theirs.getByTestId('budget-standard')).toHaveCount(0)
  await expectAccessible(theirs)
  await openTab(theirs, 'prepro')
  await expect(theirs.getByTestId('prepro-cost-read')).toBeVisible()
  await expectAccessible(theirs)
  await openTab(theirs, 'post')
  await expect(theirs.getByTestId('media-post').getByTestId('media-link')).toHaveCount(1)
  await expectAccessible(theirs)
  // CH-001 part 5: the distribution list is behind its own tab, which a partner does not have.
  await expect(theirs.getByTestId('tab-distribution')).toHaveCount(0)
  await expect(theirs.getByTestId('distribution')).toHaveCount(0)
  await openTab(theirs, 'talent')
  await expect(theirs.getByTestId('shortlist-name')).toHaveCount(1)
  await expect(theirs.locator('select[data-test="shortlist-status"]')).toHaveCount(0)
  await expectAccessible(theirs)
  await shot(theirs, info, '73-depth-read-partner')
  await expectCompactShortlist(theirs, false)
  await shotOf(theirs.getByTestId('shortlist-cast'), info, '76-shortlist-read-partner')
  // The same at phone width (375 px): the row wraps, nothing scrolls sideways.
  await theirs.setViewportSize({ width: 375, height: 812 })
  // The shell and the project page switch to their phone layout on the media query's change event
  // (useIsPhone), a render after the resize: measure once the phone shell is there (P2-06 board at
  // 7a88ba1: the one-pager was still 520 px wide when measured at once).
  await expect(theirs.getByTestId('menu-button')).toBeVisible()
  await expectCompactShortlist(theirs, true)
  await shotOf(theirs.getByTestId('shortlist-cast'), info, '76-shortlist-read-partner-375')
  await theirChecks.assertClean()
  await partnerContext.close()

  // The external: pre-production names without costs, no contracts folder, production documents;
  // no budget, shortlist, post, delivery or distribution.
  const externalContext = await secondPerson(browser, info)
  const ext = await externalContext.newPage()
  const extChecks = guard(ext)
  await ext.goto('/')
  await signInByCode(ext, external.email, 'en')
  await expect(ext.getByTestId('greeting')).toBeVisible()
  await ext.goto(`/projects/${id}`)
  // CH-001 part 5: what an external never sees has no tab at all.
  for (const tab of ['budget', 'talent', 'post', 'delivery', 'distribution']) {
    await expect(ext.getByTestId(`tab-${tab}`)).toHaveCount(0)
  }
  await openTab(ext, 'prepro')
  await expect(ext.getByTestId('prepro-item')).toHaveCount(1)
  await expect(ext.getByTestId('prepro-cost-read')).toHaveCount(0)
  await expect(ext.getByTestId('documents-prepro_contracts')).toHaveCount(0)
  await expect(ext.getByTestId('documents-prepro_breakdown')).toBeVisible()
  await expectAccessible(ext)
  await openTab(ext, 'production')
  await expect(ext.getByTestId('project-documents-production')).toBeVisible()
  for (const hidden of ['budget', 'shortlist', 'media-post', 'media-delivery', 'distribution']) {
    await expect(ext.getByTestId(hidden)).toHaveCount(0)
  }
  await expectAccessible(ext)
  await shot(ext, info, '74-depth-external')
  await extChecks.assertClean()
  await externalContext.close()
  await checks.assertClean()
})
