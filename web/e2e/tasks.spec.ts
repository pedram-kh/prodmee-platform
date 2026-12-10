// CH-010 Part A (tasks), desktop in English and the phone in Spanish, through the real API and
// screens:
// - Tasks in the menu with my open count (K6); the board: quick add in a column, the detail dialog
//   (fields, a comment), a move (the keyboard on desktop, the card's menu on the phone); the list.
// - A project's Tasks tab (the last tab), with its own quick add; Home's "Due this week".
// - K2: a task on a project is given only to someone on it (422 otherwise); taken off the project,
//   the assignee no longer sees it, the card says "No longer has access" and the creator is told.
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
  test,
  waitForMail,
} from './support'

/** A call to the API with this browser's own sign-in and company (setup and checks only). */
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

const isoDay = (offset: number): string => {
  const d = new Date()
  d.setDate(d.getDate() + offset)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

test('tasks: the menu count, the board, the detail, a move, the list, a project tab and Home (CH-010 A)', async ({
  page,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const phone = project === 'phone'
  const L = (en: string, sp: string) => (es ? sp : en)
  const checks = guard(page)
  await intoAcme(page, es)

  const title = `Tasks ${project} ${run.id}`
  const created = await api(page, 'POST', '/projects', { title, format: { code: 'film' } })
  expect(created.status).toBe(201)
  const projectId = (created.data as { data: { id: string } }).data.id

  // The menu has Tasks with my open count.
  const before = (await api(page, 'GET', '/tasks/counts')).data as { data: { open: number } }
  await page.goto('/tasks')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(L('Tasks', 'Tareas'))
  await expect(page.getByTestId('task-board')).toBeVisible()

  // "+ Add a task" at the top of To do opens the dialog (CH-011 X2): mine, in To do, created on Save.
  const name = `Call the lab ${project} ${run.id}`
  await page.getByTestId('task-add-todo').click()
  const fresh = page.getByTestId('task-new')
  await expect(fresh).toBeVisible()
  await expect(fresh.getByTestId('task-new-status')).toHaveText(L('To do', 'Por hacer'))
  await fresh.getByTestId('task-title').fill(name)
  await expectAccessible(page)
  await shot(page, info, 'ch11-task-new')
  await page.getByTestId('task-create').click()
  await expect(page.getByTestId('toast').last()).toContainText(L('Task added', 'Tarea añadida'))
  await expect(fresh).toBeHidden()
  const card = page.getByTestId('task-column-todo').locator('article', { hasText: name })
  await expect(card).toBeVisible()
  await openSidebar(page)
  await expect(page.getByTestId('nav-tasks-badge')).toHaveText(String(before.data.open + 1))
  if (phone) await page.keyboard.press('Escape')

  // The whole card opens it (X1): a click on its foot, not the title. No ⋯ menu.
  await expect(card.getByTestId('task-move')).toHaveCount(0)
  await card.getByTestId('task-people').click()
  const detail = page.getByTestId('task-detail')
  await expect(detail).toBeVisible()
  await expect.poll(() => new URL(page.url()).searchParams.get('task')).not.toBeNull()
  await detail.getByTestId('task-due-input').fill(isoDay(1))
  await detail.getByTestId('task-priority').selectOption('high')
  await detail.getByTestId('task-project-select').selectOption(projectId)
  await page.getByTestId('task-save').click()
  await expect(page.getByTestId('toast').last()).toContainText(L('Task saved', 'Tarea guardada'))
  await detail
    .getByTestId('task-comment-body')
    .fill(L('Lab confirmed Friday.', 'El laboratorio confirma el viernes.'))
  await detail.getByTestId('task-comment-post').click()
  await expect(detail.getByTestId('task-comment')).toHaveCount(1)
  await expectAccessible(page)
  await shot(page, info, 'ch10-task-detail')
  await page.keyboard.press('Escape')
  await expect(detail).toBeHidden()
  await expect(card.getByTestId('task-due')).toHaveText(L('Due tomorrow', 'Vence mañana'))
  await expect(card.getByTestId('task-project')).toHaveText(title)

  // A move to In progress: the keyboard on desktop, the dialog's status buttons on the phone (X1).
  if (phone) {
    await card.click()
    await page.getByTestId('task-status-in_progress').click()
    await page.keyboard.press('Escape')
  } else {
    // A mouse click and the dialog closed by a click: no keyboard hint on the card (X1).
    await card.click()
    await page
      .getByRole('dialog')
      .getByRole('button', { name: L('Close', 'Cerrar'), exact: true })
      .last()
      .click()
    await expect(page.getByTestId('task-detail')).toBeHidden()
    await expect(card.getByTestId('task-hint')).toHaveCount(0)
    await card.getByTestId('task-open').focus()
    await page.keyboard.press('Space')
    await page.keyboard.press('ArrowRight')
    await page.keyboard.press('Space')
  }
  const moved = page.getByTestId('task-column-in_progress').locator('article', { hasText: name })
  await expect(moved).toBeVisible()
  await expect(page.getByTestId('toast').last()).toContainText(
    L(`${name} moved to In progress`, `${name} movida a En curso`),
  )
  const reread = (await api(page, 'GET', `/tasks?filter[project]=${projectId}`)).data as {
    data: { id: string; status: string }[]
  }
  expect(reread.data.map((t) => t.status)).toEqual(['in_progress'])
  const taskId = reread.data[0]!.id
  if (phone) {
    await expect(page.getByTestId('task-strip')).toBeVisible()
    // The board scrolls inside itself; the page never scrolls sideways.
    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
      ),
    ).toBe(0)
  }
  await expectAccessible(page)
  await shot(page, info, 'ch10-tasks-board')

  // CH-011 X7: Done collapses to a strip, remembered after a reload; then it opens again.
  await page.getByTestId('task-collapse-done').click()
  await page.reload()
  await expect(page.getByTestId('task-column-done')).toHaveClass(/col--collapsed/)
  await expect(page.getByTestId('task-column-body-done')).toBeHidden()
  await expectAccessible(page)
  await shot(page, info, 'ch11-tasks-collapsed')
  await page.getByTestId('task-collapse-done').click()
  await expect(page.getByTestId('task-column-done')).not.toHaveClass(/col--collapsed/)

  // The list.
  await page.getByTestId('task-view-list').click()
  await expect.poll(() => new URL(page.url()).searchParams.get('view')).toBe('list')
  await expect(page.getByTestId('task-open').filter({ hasText: name })).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'ch10-tasks-list')

  // The project's Tasks tab, the last one, with its own "+ Add a task" (X2).
  await page.goto(`/projects/${projectId}`)
  const tabs = page.locator('[data-test^="tab-"][role="tab"]')
  await expect(tabs.last()).toHaveAttribute('data-test', 'tab-tasks')
  await openTab(page, 'tasks')
  const tab = page.getByTestId('project-tasks')
  await expect(tab.getByText(name)).toBeVisible()
  const second = `Book the mix ${project} ${run.id}`
  await tab.getByTestId('project-task-add').click()
  await page.getByTestId('task-new').getByTestId('task-title').fill(second)
  await page.getByTestId('task-create').click()
  await expect(tab.getByText(second)).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'ch10-project-tasks')

  // Home: due this week has the task due tomorrow (not the one with no date).
  await page.goto('/')
  const due = page.getByTestId('home-due')
  await expect(due.getByText(name)).toBeVisible()
  await expect(due.getByText(second)).toHaveCount(0)
  await expectAccessible(page)
  await shot(page, info, 'ch10-home-due')

  // K2: someone not on the project cannot be given the task; once on it they can; taken off it,
  // they no longer see it, the card says so and the creator is told.
  const gil = { email: `tasks-${project}-${run.id}@example.test`, name: `Gil Tasks ${project}` }
  const company = (await page.evaluate(() => localStorage.getItem('prodmee.company')))!
  artisan(
    'user:create',
    `--email=${gil.email}`,
    `--name=${gil.name}`,
    `--locale=${es ? 'es' : 'en'}`,
  )
  artisan('company:add-member', `--company=${company}`, `--email=${gil.email}`, '--role=member')
  const members = (await api(page, 'GET', '/company/members?limit=100')).data as {
    data: { id: string; user: { id: string; email: string } }[]
  }
  const gilMember = members.data.find((m) => m.user.email === gil.email)!
  // Several people (X3): Gil is added beside me.
  const shown = (await api(page, 'GET', `/tasks/${taskId}`)).data as {
    data: { assignees: { id: string }[] }
  }
  const both = [...shown.data.assignees.map((a) => a.id), gilMember.user.id]
  const refused = await api(page, 'PATCH', `/tasks/${taskId}`, { assigneeIds: both })
  expect(refused.status).toBe(422)
  expect(
    (await api(page, 'POST', `/projects/${projectId}/people`, { membershipId: gilMember.id }))
      .status,
  ).toBe(200)
  expect((await api(page, 'PATCH', `/tasks/${taskId}`, { assigneeIds: both })).status).toBe(200)
  await page.goto('/tasks?person=all&project=' + projectId)
  await expect(page.locator('article', { hasText: name }).getByTestId('task-face')).toHaveCount(2)
  await shot(page, info, 'ch11-task-card-people')
  const gilToken = await tokenFor(page.request, gil.email)
  const asGil = async () =>
    (
      await page.request.get(`/api/v1/tasks/${taskId}`, {
        headers: {
          Authorization: `Bearer ${gilToken}`,
          'X-Company': company,
          Accept: 'application/json',
        },
      })
    ).status()
  expect(await asGil()).toBe(200)
  expect(
    (await api(page, 'DELETE', `/projects/${projectId}/people/${gilMember.user.id}`)).status,
  ).toBe(200)
  expect(await asGil()).toBe(404)
  await page.goto('/tasks?person=all&project=' + projectId)
  const lost = page.locator('article', { hasText: name })
  await expect(lost.getByTestId('task-noaccess')).toHaveText(
    L(`${gil.name} no longer has access`, `${gil.name} ya no tiene acceso`),
  )
  const notes = (await api(page, 'GET', '/me/notifications?limit=20')).data as {
    data: { type: string; data: Record<string, unknown> }[]
  }
  expect(
    notes.data.filter((n) => n.type === 'task_assignee_lost_access' && n.data['task'] === taskId),
  ).toHaveLength(1)

  // Tidy: the project is archived (its tasks stay, P6) so the shared board stays short.
  expect((await api(page, 'POST', `/projects/${projectId}/archive`)).status).toBe(200)
  await checks.assertClean()
})
