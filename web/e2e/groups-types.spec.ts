// CH-008 (groups) and CH-009 (the greenlight pill, the production type), desktop in English and the
// phone in Spanish, through the real API and screens:
// - The owner makes a group on the Team page and puts the member in it; adds the group to a project
//   on its People tab: the member is listed "via" the group and reaches the project; taking the
//   group off ends it (G1–G3). The board filters by the group (G4).
// - A Co-production project with a pipeline: its card is tagged "Coprod" and its pill reads
//   "Greenlight · In progress" (F10, F11d); Details shows the type under Budget (F11b); More
//   filters has "Prod type" and "Group" (F11c, G4).
import type { APIRequestContext, Page } from '@playwright/test'

import {
  artisan,
  codeFrom,
  expect,
  expectAccessible,
  guard,
  openSidebar,
  openTab,
  readRun,
  shot,
  shotOf,
  test,
  waitForMail,
} from './support'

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

/** A bearer token for another person, by email code (as the sign-in page does). */
async function tokenFor(request: APIRequestContext, email: string): Promise<string> {
  let since = Date.now()
  let asked = await request.post('/api/v1/auth/login-code', { data: { email } })
  if (asked.status() === 429) {
    const wait = Number(asked.headers()['retry-after'] ?? '60') + 1
    test.info().setTimeout(test.info().timeout + (wait + 10) * 1000)
    await new Promise((resolve) => setTimeout(resolve, wait * 1000))
    since = Date.now()
    asked = await request.post('/api/v1/auth/login-code', { data: { email } })
  }
  expect(asked.status(), `code request for ${email}`).toBe(202)
  const mail = await waitForMail(email, since, (s) => /sign-in code|código de acceso/i.test(s))
  const signedIn = await request.post('/api/v1/auth/login', {
    data: { email, code: codeFrom(mail.text) },
  })
  expect(signedIn.status(), `sign-in of ${email}`).toBe(200)
  return ((await signedIn.json()) as { data: { token: string } }).data.token
}

async function intoAcme(page: Page, es: boolean): Promise<string> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  return (await page.evaluate(() => localStorage.getItem('prodmee.company')))!
}

test('groups: make one, put the member in it, add it to a project, filter by it, take it off (CH-008)', async ({
  page,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const L = (en: string, sp: string) => (es ? sp : en)
  const checks = guard(page)
  const company = await intoAcme(page, es)
  // A member of this test's own (not the run's shared member: being put on a project through the
  // group notifies them, which another spec counts).
  const mia = { email: `gil-${project}-${run.id}@example.test`, name: 'Gil Groups' }
  artisan(
    'user:create',
    `--email=${mia.email}`,
    `--name=${mia.name}`,
    `--locale=${es ? 'es' : 'en'}`,
  )
  artisan('company:add-member', `--company=${company}`, `--email=${mia.email}`, '--role=member')

  // The project, through the API; the member is not on it.
  const title = `Groups ${project} ${run.id}`
  const created = await api(page, 'POST', '/projects', { title, format: { code: 'film' } })
  expect(created.status).toBe(201)
  const id = (created.data as { data: { id: string } }).data.id
  const asMia = async (path: string): Promise<number> =>
    (
      await page.request.get(`/api/v1${path}`, {
        headers: {
          Authorization: `Bearer ${miaToken}`,
          'X-Company': company,
          Accept: 'application/json',
        },
      })
    ).status()
  const miaToken = await tokenFor(page.request, mia.email)
  expect(await asMia(`/projects/${id}`)).toBe(404)

  // G1, G2: the group on the Team page, the member in it.
  const group = `Mexico ${project} ${run.id}`
  await page.goto('/members')
  await expect(page.getByTestId('groups')).toBeVisible()
  await page.getByTestId('group-new').click()
  await page.getByTestId('group-name').fill(group)
  await page.getByTestId('group-save').click()
  await expect(page.getByTestId('toast').last()).toContainText(L('Group created', 'Grupo creado'))
  const card = page.getByTestId(`group-${group}`)
  await expect(card).toBeVisible()
  await card.getByTestId('group-add-person').selectOption({ label: mia.name })
  await expect(card.getByTestId('group-person')).toHaveText([mia.name])
  await expect(page.getByTestId(`member-${mia.email}`).getByTestId('member-group')).toContainText(
    group,
  )
  await expectAccessible(page)
  await shot(page, info, 'ch8-team-groups')

  // G3: the group on the project's People tab; the member is listed via it and reaches it.
  await page.goto(`/projects/${id}`)
  await openTab(page, 'people')
  const people = page.getByTestId('project-people')
  await people.getByTestId('groups-choice').selectOption({ label: group })
  await people.getByTestId('groups-add-submit').click()
  await expect(people.getByTestId(`project-group-${group}`)).toBeVisible()
  const miaRow = people.locator('[data-test^="person-"]', { hasText: mia.name })
  await expect(miaRow.getByTestId('person-via')).toHaveText(`${L('via', 'vía')} ${group}`)
  await expect(miaRow.locator('[data-test^="person-remove-"]')).toHaveCount(0)
  await expectAccessible(page)
  await shotOf(people, info, 'ch8-people-group')
  expect(await asMia(`/projects/${id}`)).toBe(200)

  // G4: the board filtered by the group lists this project.
  await page.goto('/slate')
  await page.getByTestId('filter-more').click()
  await page.getByTestId('filter-group').selectOption({ label: group })
  await expect(page).toHaveURL(/group=/)
  await page.keyboard.press('Escape')
  await expect(page.locator('[data-project]', { hasText: title })).toBeVisible()
  await shot(page, info, 'ch8-board-group-filter')

  // Taking the group off ends the member's access (she is not on it herself).
  await page.goto(`/projects/${id}`)
  await openTab(page, 'people')
  await people.getByTestId(`project-group-${group}`).getByTestId('project-group-remove').click()
  await page.getByTestId('confirm-ok').click()
  await expect(people.getByTestId(`project-group-${group}`)).toHaveCount(0)
  expect(await asMia(`/projects/${id}`)).toBe(404)

  // Leave the run as found: the group removed.
  await page.goto('/members')
  await page.getByTestId(`group-${group}`).getByTestId('group-remove').click()
  await page.getByTestId('confirm-ok').click()
  await expect(page.getByTestId(`group-${group}`)).toHaveCount(0)
  // And the project archived: later specs pick from the company's live projects.
  expect((await api(page, 'POST', `/projects/${id}/archive`)).status).toBe(200)
  await checks.assertClean()
})

test('the greenlight pill and the production type: card, project page, Details, More filters (CH-009)', async ({
  page,
}, info) => {
  test.setTimeout(180_000)
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const L = (en: string, sp: string) => (es ? sp : en)
  const checks = guard(page)
  await intoAcme(page, es)

  const title = `Types ${project} ${run.id}`
  const created = await api(page, 'POST', '/projects', {
    title,
    format: { code: 'series' },
    productionType: 'coproduction',
  })
  expect(created.status).toBe(201)
  const id = (created.data as { data: { id: string } }).data.id
  expect((await api(page, 'POST', `/projects/${id}/greenlight`)).status).toBe(201)

  // F10, F11d: the card's tag and pill.
  await page.goto('/slate')
  const card = page.locator('[data-project]', { hasText: title })
  await card.scrollIntoViewIfNeeded()
  await expect(card.getByTestId('card-coprod')).toHaveText('Coprod')
  await expect(card.getByTestId('card-greenlight')).toHaveText(
    L('Greenlight · In progress', 'Luz verde · En curso'),
  )
  await shotOf(card, info, 'ch9-card-pill-tag')
  await shot(page, info, 'ch9-board')

  // F11c, G4: "Prod type" (and "Group") under More filters.
  await page.getByTestId('filter-more').click()
  await expect(page.getByTestId('filter-prod-type')).toBeVisible()
  await page.getByTestId('filter-prod-type').selectOption('coproduction')
  await expect(page).toHaveURL(/prodType=coproduction/)
  await expectAccessible(page)
  await shot(page, info, 'ch9-more-filters')
  await page.keyboard.press('Escape')
  // An old address with the co-production filter still works, read as the type.
  await page.goto('/slate?coprod=yes')
  await page.getByTestId('filter-more').click()
  await expect(page.getByTestId('filter-prod-type')).toHaveValue('coproduction')
  await page.keyboard.press('Escape')

  // F10 on the project page; F11b in Details under Budget.
  await page.goto(`/projects/${id}`)
  await expect(page.getByTestId('project-greenlight-status')).toHaveText(
    L('Greenlight · In progress', 'Luz verde · En curso'),
  )
  const details = page.getByTestId('project-details')
  const labels = await details.locator('dt').allTextContents()
  expect(labels.slice(-2)).toEqual([
    L('Budget', 'Presupuesto'),
    L('Production type', 'Tipo de producción'),
  ])
  await expect(details).toContainText(L('Co-production', 'Coproducción'))
  await expectAccessible(page)
  await shot(page, info, 'ch9-project-page')
  await shotOf(details, info, 'ch9-details')
  // Leave the run as found: the project archived (later specs pick from the live projects).
  expect((await api(page, 'POST', `/projects/${id}/archive`)).status).toBe(200)
  await checks.assertClean()
})
