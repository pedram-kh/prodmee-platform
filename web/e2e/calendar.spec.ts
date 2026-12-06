// CH-010 Part B (the calendar), desktop in English and the phone in Spanish, through the real API
// and screens:
// - Calendar in the menu; the month with a project event added from a day; the week and the day;
//   a drag to another day (desktop); the type legend; the tasks layer.
// - A personal event: seen by its creator and its invitee; never by the owner (K1); the invitee is
//   told; the project event is in the company activity, the personal one never.
// - The phone: the agenda and "+ New event".
import type { APIRequestContext, Page } from '@playwright/test'

import {
  artisan,
  codeFrom,
  expect,
  expectAccessible,
  guard,
  openSidebar,
  readRun,
  shot,
  test,
  waitForMail,
} from './support'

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

/** A day of a month far ahead, so the run's events never meet another spec's or today's. */
const DAY = (d: number) => `2028-02-${String(d).padStart(2, '0')}`

test('calendar: a project event from a day, a move, week and day, the tasks layer; a personal event stays private (CH-010 B)', async ({
  page,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const phone = project === 'phone'
  const L = (en: string, sp: string) => (es ? sp : en)
  const checks = guard(page)
  const company = await intoAcme(page, es)

  const title = `Calendar ${project} ${run.id}`
  const created = await api(page, 'POST', '/projects', { title, format: { code: 'film' } })
  expect(created.status).toBe(201)
  const projectId = (created.data as { data: { id: string } }).data.id

  // Calendar in the menu (on the phone the drawer is still open from the company switch); the month
  // of February 2028, filtered to the project.
  if (!phone) await openSidebar(page)
  await page.getByTestId('nav-calendar').click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(L('Calendar', 'Calendario'))
  await page.goto(`/calendar?day=${DAY(10)}&filter=${projectId}`)
  await expect(page.getByTestId('calendar-legend')).toBeVisible()

  const shoot = `Shoot ${project} ${run.id}`
  if (phone) {
    await expect(page.getByTestId('calendar-agenda-empty')).toBeVisible()
    await page.getByTestId('calendar-new').click()
    await page.getByTestId('event-starts-on').fill(DAY(10))
  } else {
    // CH-011 X4: a click anywhere in the day's cell (not its number) adds an event that day, a
    // one-hour timed event at 10:00 (not today); "All day" is a tick box, ticked here.
    await page.getByTestId(`calendar-day-${DAY(10)}`).click({ position: { x: 60, y: 70 } })
  }
  const dialog = page.getByTestId('event-dialog')
  await expect(dialog).toBeVisible()
  if (!phone) {
    await expect(dialog.getByTestId('event-start-day')).toHaveValue(DAY(10))
    await expect(dialog.getByTestId('event-start-time')).toHaveValue('10:00')
    await expect(dialog.getByTestId('event-end-time')).toHaveValue('11:00')
    await expect(dialog.getByTestId('event-all-day').locator('input')).not.toBeChecked()
    await expectAccessible(page)
    await shot(page, info, 'ch11-calendar-new-timed')
    await dialog.getByTestId('event-all-day').locator('input').check()
  }
  await expect(dialog.getByTestId('event-project')).toHaveValue(projectId)
  await dialog.getByTestId('event-title').fill(shoot)
  await dialog.getByTestId('event-type').selectOption('shoot')
  await expectAccessible(page)
  await page.getByTestId('event-save').click()
  await expect(page.getByTestId('toast').last()).toContainText(L('Event added', 'Evento añadido'))
  const chip = page.getByTestId('event-chip').filter({ hasText: shoot })
  await expect(chip).toBeVisible()
  const listed = (
    await api(page, 'GET', `/events?from=${DAY(1)}&to=${DAY(29)}&filter[project]=${projectId}`)
  ).data as {
    data: { id: string; startsOn: string }[]
  }
  expect(listed.data.map((e) => e.startsOn)).toEqual([DAY(10)])
  const shootId = listed.data[0]!.id

  if (phone) {
    await expect(page.getByTestId(`agenda-${DAY(10)}`)).toContainText(shoot)
    await expectAccessible(page)
    await shot(page, info, 'ch10-calendar-agenda')
  } else {
    // Drag to the 12th.
    await chip.dragTo(page.getByTestId(`calendar-day-${DAY(12)}`))
    await expect(
      page.getByTestId(`calendar-day-${DAY(12)}`).getByTestId('event-chip'),
    ).toContainText(shoot)
    const moved = (await api(page, 'GET', `/events/${shootId}`)).data as {
      data: { startsOn: string }
    }
    expect(moved.data.startsOn).toBe(DAY(12))
    // CH-011 X5: a deadline and a delivery side by side, each in its own colour.
    for (const [type, day] of [
      ['deadline', DAY(15)],
      ['delivery', DAY(16)],
    ] as const) {
      const made = await api(page, 'POST', '/events', {
        title: `${type} ${run.id}`,
        type,
        projectId,
        allDay: true,
        startsOn: day,
        endsOn: null,
      })
      expect(made.status).toBe(201)
    }
    await page.reload()
    const colour = (type: string) =>
      page
        .getByTestId('event-chip')
        .filter({ hasText: `${type} ${run.id}` })
        .evaluate((el) => getComputedStyle(el).borderLeftColor)
    expect(await colour('deadline')).not.toBe(await colour('delivery'))
    await expectAccessible(page)
    await shot(page, info, 'ch10-calendar-month')
    await shot(page, info, 'ch11-calendar-types')

    // A timed event from the week's 10:00 slot; then the day view.
    await page.getByTestId('calendar-view-week').click()
    await expect.poll(() => new URL(page.url()).searchParams.get('view')).toBe('week')
    await page.getByTestId(`calendar-slot-${DAY(10)}-10`).click()
    await dialog.getByTestId('event-title').fill(`Read-through ${run.id}`)
    await dialog.getByTestId('event-type').selectOption('meeting')
    await expect(dialog.getByTestId('event-start-time')).toHaveValue('10:00')
    await page.getByTestId('event-save').click()
    await expect(
      page.getByTestId(`calendar-col-${DAY(10)}`).getByTestId('event-chip'),
    ).toContainText('Read-through')
    await expectAccessible(page)
    await shot(page, info, 'ch10-calendar-week')
    await page.getByTestId('calendar-view-day').click()
    await expect(page.getByTestId('calendar-title')).toContainText('2028')
    await expectAccessible(page)
    await shot(page, info, 'ch10-calendar-day')
    await page.getByTestId('calendar-view-month').click()
  }

  // The tasks layer: a task due on the 15th shows when the layer is on.
  const task = await api(page, 'POST', '/tasks', {
    title: `Due ${run.id}`,
    projectId,
    dueOn: DAY(15),
  })
  expect(task.status).toBe(201)
  await page.getByTestId('calendar-tasks-layer').locator('input').check()
  await expect(page.getByTestId('calendar-task').filter({ hasText: `Due ${run.id}` })).toBeVisible()
  await page.getByTestId('calendar-tasks-layer').locator('input').uncheck()

  // K1: a member's personal event, with an invitee; the owner (this browser) never sees it.
  const ana = { email: `cal-a-${project}-${run.id}@example.test`, name: `Ana Cal ${project}` }
  const leo = { email: `cal-l-${project}-${run.id}@example.test`, name: `Leo Cal ${project}` }
  for (const p of [ana, leo]) {
    artisan('user:create', `--email=${p.email}`, `--name=${p.name}`, `--locale=${es ? 'es' : 'en'}`)
    artisan('company:add-member', `--company=${company}`, `--email=${p.email}`, '--role=member')
  }
  const members = (await api(page, 'GET', '/company/members?limit=100')).data as {
    data: { user: { id: string; email: string } }[]
  }
  const leoId = members.data.find((m) => m.user.email === leo.email)!.user.id
  const anaToken = await tokenFor(page.request, ana.email)
  const leoToken = await tokenFor(page.request, leo.email)
  const as = (token: string) => ({
    Authorization: `Bearer ${token}`,
    'X-Company': company,
    Accept: 'application/json',
  })
  const dentist = `Dentist ${project} ${run.id}`
  const made = await page.request.post('/api/v1/events', {
    headers: as(anaToken),
    data: { title: dentist, allDay: true, startsOn: DAY(14), invitees: [leoId] },
  })
  expect(made.status()).toBe(201)
  const dentistId = ((await made.json()) as { data: { id: string } }).data.id
  const titles = async (headers: Record<string, string>) =>
    (
      (await (
        await page.request.get(`/api/v1/events?from=${DAY(1)}&to=${DAY(29)}`, { headers })
      ).json()) as {
        data: { title: string }[]
      }
    ).data.map((e) => e.title)
  expect(await titles(as(leoToken))).toContain(dentist)
  expect((await api(page, 'GET', `/events/${dentistId}`)).status).toBe(404)
  const ownerSees = (await api(page, 'GET', `/events?from=${DAY(1)}&to=${DAY(29)}`)).data as {
    data: { title: string }[]
  }
  expect(ownerSees.data.map((e) => e.title)).not.toContain(dentist)
  const leoNotes = (await (
    await page.request.get('/api/v1/me/notifications?limit=20', { headers: as(leoToken) })
  ).json()) as { data: { type: string; data: Record<string, unknown> }[] }
  expect(
    leoNotes.data.filter((n) => n.type === 'event_invited' && n.data['event'] === dentistId),
  ).toHaveLength(1)
  const activity = (await api(page, 'GET', '/company/activity')).data as {
    data: { event: string; subject: { id: string } | null }[]
  }
  const ids = activity.data.map((a) => a.subject?.id)
  expect(ids).toContain(shootId)
  expect(ids).not.toContain(dentistId)

  // Tidy: the project is archived (its events stay, P6).
  expect((await api(page, 'POST', `/projects/${projectId}/archive`)).status).toBe(200)
  await checks.assertClean()
})

test('subscribe: make the link, read it as a calendar app would, replace it, the company switch (CH-010 C)', async ({
  page,
}, info) => {
  test.setTimeout(180_000)
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const L = (en: string, sp: string) => (es ? sp : en)
  const checks = guard(page)
  await intoAcme(page, es)
  if (project === 'phone') await page.keyboard.press('Escape')

  // A personal event of mine, in the window (today), so the feed has something of its own.
  const today = new Date().toISOString().slice(0, 10)
  const mine = `Feed ${project} ${run.id}`
  expect(
    (await api(page, 'POST', '/events', { title: mine, allDay: true, startsOn: today })).status,
  ).toBe(201)

  await page.goto('/calendar')
  await page.getByTestId('calendar-subscribe').click()
  const dialog = page.getByTestId('subscribe-dialog')
  await expect(dialog).toBeVisible()
  await expect(dialog.getByTestId('feed-risk')).toBeVisible()
  await expect(dialog.getByTestId('feed-google-note')).toBeVisible()
  await page.getByTestId('feed-make').click()
  await expect(page.getByTestId('toast').last()).toContainText(
    L('Your link is ready', 'Tu enlace está listo'),
  )
  const url = await dialog.getByTestId('feed-url').inputValue()
  expect(url).toMatch(/\/api\/v1\/public\/calendar\/cal_[A-Za-z0-9_-]{43}\.ics$/)
  await expectAccessible(page)
  await shot(page, info, 'ch10-subscribe-dialog')

  // A calendar app: no session, no company.
  const path = new URL(url).pathname
  const first = await page.request.get(path, { headers: { Authorization: '' } })
  expect(first.status()).toBe(200)
  expect(first.headers()['content-type']).toContain('text/calendar')
  expect(first.headers()['cache-control']).toContain('no-store')
  expect(await first.text()).toContain(`SUMMARY:${mine}`)

  // Replace: the old address stops at once.
  await page.getByTestId('feed-replace').click()
  await page.getByTestId('confirm-ok').click()
  await expect(page.getByTestId('toast').last()).toContainText(
    L('Link replaced', 'Enlace cambiado'),
  )
  const replaced = await dialog.getByTestId('feed-url').inputValue()
  expect(replaced).not.toBe(url)
  expect((await page.request.get(path)).status()).toBe(404)
  const newPath = new URL(replaced).pathname
  expect((await page.request.get(newPath)).status()).toBe(200)

  // The company switch (P8): off, the link is not available; on again, it works again.
  expect((await api(page, 'PATCH', '/company', { calendarFeedsAllowed: false })).status).toBe(200)
  expect((await page.request.get(newPath)).status()).toBe(404)
  await page.goto('/company/settings')
  const toggle = page.getByTestId('settings-calendar-feeds-allowed').locator('input')
  await expect(toggle).not.toBeChecked()
  await toggle.check()
  await expect(page.getByTestId('toast').last()).toContainText(
    L('Settings saved', 'Ajustes guardados'),
  )
  expect((await page.request.get(newPath)).status()).toBe(200)

  // Tidy: the link off.
  expect((await api(page, 'DELETE', '/me/calendar-feed')).status).toBe(204)
  expect((await page.request.get(newPath)).status()).toBe(404)
  await checks.assertClean()
})
