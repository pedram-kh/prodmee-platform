import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import type { TaskResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { toastState } from '@/shared/design-system/toast'
import { useNotificationsStore } from '@/shared/notifications/notificationsStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import DueThisWeek from './DueThisWeek.vue'
import TaskBoard from './TaskBoard.vue'
import TaskCard from './TaskCard.vue'
import TasksPage from './TasksPage.vue'
import { daysUntil, dueLabel } from './tasks'

/*
 * CH-010 Part A: the tasks door on the web (T2, T3a, T3d; K6). CH-011 (Pedram 2026-12-06): the whole
 * card opens it and has no ⋯ menu, the keyboard hint only on keyboard focus (X1); "+ Add a task"
 * opens the dialog, created on Save (X2, replacing T3b's inline add); several people per task (X3).
 */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1TasksIndex: vi.fn(),
  v1TasksStatus: vi.fn(),
  v1TasksStore: vi.fn(),
  v1TasksCounts: vi.fn(),
  v1TasksShow: vi.fn(),
  v1TasksCommentsIndex: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1ProjectsIndex: vi.fn(),
  v1CompanyGroupsIndex: vi.fn(),
  v1MeNotificationsUnread: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const iso = (offset: number) => {
  const d = new Date()
  d.setDate(d.getDate() + offset)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function task(over: Partial<TaskResource> = {}): TaskResource {
  return {
    id: 't1',
    title: 'Send the deck',
    description: null,
    status: 'todo',
    priority: 'high',
    dueOn: null,
    overdue: false,
    project: null,
    assignees: [{ id: 'u1', name: 'Ana García', photo: null, hasAccess: true }],
    createdBy: { id: 'u1', name: 'Ana García' },
    commentCount: 0,
    completedAt: null,
    createdAt: '2026-12-01T10:00:00Z',
    updatedAt: '2026-12-01T10:00:00Z',
    can: { update: true, move: true, comment: true, delete: true },
    ...over,
  } as TaskResource
}

beforeEach(() => {
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany(ACME)
  const company = useCompanyStore()
  company.companies = [{ id: ACME, name: 'Acme Films', role: 'member' }] as never
  company.select(ACME)
  useAuthStore().user = { id: 'u1', name: 'Ana García' } as never
  vi.clearAllMocks()
  vi.mocked(api.v1TasksCounts).mockResolvedValue(reply(200, { data: { open: 0, overdue: 0 } }))
  vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(200, { data: { unread: 0 } }))
  vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
    reply(200, {
      data: [
        { status: 'active', role: 'member', user: { id: 'u1', name: 'Ana García' } },
        { status: 'active', role: 'admin', user: { id: 'u2', name: 'Bea Ruiz' } },
        { status: 'active', role: 'external', user: { id: 'u3', name: 'Ext Person' } },
      ],
    }),
  )
  vi.mocked(api.v1ProjectsIndex).mockResolvedValue(
    reply(200, {
      data: [
        { id: 'p1', title: 'Night Shift', audience: 'internal', archivedAt: null },
        { id: 'p2', title: 'Shared', audience: 'partner', archivedAt: null },
      ],
    }),
  )
  vi.mocked(api.v1CompanyGroupsIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe('due labels', () => {
  it('counts calendar days and names today, tomorrow, soon, later and overdue', () => {
    const t = (key: string, v?: Record<string, unknown>) => `${key}${v ? JSON.stringify(v) : ''}`
    expect(daysUntil(iso(0))).toBe(0)
    expect(dueLabel({ dueOn: null, overdue: false, status: 'todo' }, t)).toBe('')
    expect(dueLabel({ dueOn: iso(0), overdue: false, status: 'todo' }, t)).toBe('tasks.due.today')
    expect(dueLabel({ dueOn: iso(1), overdue: false, status: 'todo' }, t)).toBe(
      'tasks.due.tomorrow',
    )
    expect(dueLabel({ dueOn: iso(4), overdue: false, status: 'todo' }, t)).toBe(
      'tasks.due.inDays{"n":4}',
    )
    expect(dueLabel({ dueOn: iso(-3), overdue: true, status: 'todo' }, t)).toBe(
      'tasks.due.overdue{"n":3}',
    )
    // A done task is never "overdue", whatever its date.
    expect(dueLabel({ dueOn: iso(-3), overdue: true, status: 'done' }, t)).toContain('tasks.due.on')
  })
})

describe('TaskBoard', () => {
  const tasks = [
    task(),
    task({ id: 't2', title: 'Book the room', status: 'review' }),
    task({
      id: 't3',
      title: 'Old',
      status: 'done',
      can: { update: false, move: false, comment: false, delete: false },
    }),
  ]

  it('shows the four columns with counts; "+ Add a task" asks for a new task in that column (X2); no axe violations', async () => {
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    expect(wrapper.get('[data-test="task-count-todo"]').text()).toBe('1')
    expect(wrapper.get('[data-test="task-count-in_progress"]').text()).toBe('0')
    expect(wrapper.get('[data-test="task-count-review"]').text()).toBe('1')
    expect(wrapper.get('[data-test="task-count-done"]').text()).toBe('1')
    const add = wrapper.get('[data-test="task-add-review"]')
    expect(add.element.tagName).toBe('BUTTON')
    expect(add.attributes('aria-label')).toBe('Add a task to Review')
    await add.trigger('click')
    expect(wrapper.emitted('create')).toEqual([['review']])
    expect(wrapper.find('input').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it('X1: a click anywhere on the card opens it; there is no ⋯ menu', async () => {
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    expect(wrapper.find('[data-test="task-move"]').exists()).toBe(false)
    await wrapper.get('[data-test="task-t2"] .card__meta').trigger('click')
    await wrapper.get('[data-test="task-t1"] [data-test="task-people"]').trigger('click')
    expect(wrapper.emitted('open')).toEqual([[tasks[1]], [tasks[0]]])
  })

  it('X1: the "Space to pick up" hint shows on keyboard focus only, never after a click or a tap', async () => {
    let visible = false
    const matches = Element.prototype.matches
    const spy = vi.spyOn(Element.prototype, 'matches').mockImplementation(function (
      this: Element,
      selector: string,
    ) {
      return selector === ':focus-visible' ? visible : matches.call(this, selector)
    })
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    const title = wrapper.get('[data-test="task-t1"] [data-test="task-open"]')
    await title.trigger('focus') // a click or a tap: not :focus-visible
    expect(wrapper.find('[data-test="task-hint"]').exists()).toBe(false)
    await title.trigger('blur')
    visible = true
    await title.trigger('focus') // Tab
    expect(wrapper.get('[data-test="task-hint"]').text()).toBe('Space to pick up')
    spy.mockRestore()
  })

  it('X7: a column collapses to a strip and back, remembered per person; a card still drops on it', async () => {
    localStorage.clear()
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    const arrow = wrapper.get('[data-test="task-collapse-review"]')
    expect(arrow.attributes('title')).toBe('Collapse')
    expect(arrow.attributes('aria-label')).toBe('Collapse Review')
    expect(arrow.attributes('aria-expanded')).toBe('true')
    await arrow.trigger('click')
    const column = wrapper.get('[data-test="task-column-review"]')
    expect(column.classes()).toContain('col--collapsed')
    expect(wrapper.get('[data-test="task-column-body-review"]').isVisible()).toBe(false)
    expect(wrapper.get('[data-test="task-count-review"]').text()).toBe('1')
    expect(arrow.attributes('title')).toBe('Expand')
    expect(JSON.parse(localStorage.getItem('prodmee.board.tasks.collapsed.u1')!)).toEqual([
      'review',
    ])
    // A drag onto the collapsed column moves the card there.
    const transfer = { setData: vi.fn(), effectAllowed: '', dropEffect: '' }
    await wrapper.get('[data-test="task-t1"]').trigger('dragstart', { dataTransfer: transfer })
    await column.trigger('dragover', { dataTransfer: transfer })
    await column.trigger('drop', { dataTransfer: transfer })
    expect(wrapper.emitted('move')).toEqual([[tasks[0], 'review']])
    wrapper.unmount()
    // Remembered: a new board opens with Review collapsed.
    const again = mountUi(TaskBoard, { props: { tasks } })
    expect(again.get('[data-test="task-column-review"]').classes()).toContain('col--collapsed')
    await again.get('[data-test="task-collapse-review"]').trigger('click')
    expect(again.get('[data-test="task-column-body-review"]').isVisible()).toBe(true)
    await expectNoA11yViolations(again.element)
  })

  it('X7: storage refused (a private window): the columns still collapse, nothing breaks', async () => {
    const set = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('QuotaExceededError')
    })
    const get = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('SecurityError')
    })
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    await wrapper.get('[data-test="task-collapse-done"]').trigger('click')
    expect(wrapper.get('[data-test="task-column-done"]').classes()).toContain('col--collapsed')
    set.mockRestore()
    get.mockRestore()
  })

  it('moves a card with the keyboard (Space, arrows, Space), announcing each step', async () => {
    const wrapper = mountUi(TaskBoard, { props: { tasks } })
    const card = wrapper.get('[data-test="task-t1"] [data-test="task-open"]')
    await card.trigger('focus')
    await card.trigger('keydown', { key: ' ' })
    await card.trigger('keydown', { key: 'ArrowRight' })
    await card.trigger('keydown', { key: 'ArrowRight' })
    await card.trigger('keydown', { key: ' ' })
    expect(wrapper.emitted('move')).toEqual([[tasks[0], 'review']])
    expect(wrapper.emitted('announce')!.map((a) => a[0])).toEqual([
      'Picked up Send the deck, in To do.',
      'Over In progress.',
      'Over Review.',
    ])
    // Escape cancels; a card this person may not move does not pick up.
    await card.trigger('keydown', { key: ' ' })
    await card.trigger('keydown', { key: 'Escape' })
    expect(wrapper.emitted('move')).toHaveLength(1)
    const locked = wrapper.get('[data-test="task-t3"] [data-test="task-open"]')
    await locked.trigger('keydown', { key: ' ' })
    expect(wrapper.emitted('announce')!.slice(-1)[0]![0]).toBe('Send the deck: move cancelled.')
  })
})

describe('TaskCard people (X3)', () => {
  const person = (id: string, name: string, hasAccess = true) => ({
    id,
    name,
    photo: null,
    hasAccess,
  })

  it('shows up to three faces and "+n", names everyone for a screen reader, and marks who lost access', () => {
    const wrapper = mountUi(TaskCard, {
      props: {
        task: task({
          assignees: [
            person('u1', 'Ana García'),
            person('u2', 'Bea Ruiz', false),
            person('u3', 'Carla Díaz'),
            person('u4', 'Dani Sol'),
            person('u5', 'Eva Mar'),
          ],
        }),
        draggable: true,
        picked: false,
      },
    })
    expect(wrapper.findAll('[data-test="task-face"]')).toHaveLength(3)
    expect(wrapper.get('[data-test="task-more"]').text()).toBe('+2')
    expect(wrapper.get('[data-test="task-people"]').text()).toContain(
      'Assigned to Ana García, Bea Ruiz, Carla Díaz, Dani Sol, Eva Mar',
    )
    expect(wrapper.findAll('[data-test="task-face"]')[1]!.attributes('title')).toBe(
      'Bea Ruiz no longer has access',
    )
    expect(wrapper.get('[data-test="task-noaccess"]').text()).toBe('Bea Ruiz no longer has access')
  })

  it('one person: the face and the name; nobody: "Unassigned"; three: no "+n"', () => {
    const one = mountUi(TaskCard, { props: { task: task(), draggable: false, picked: false } })
    expect(one.findAll('[data-test="task-face"]')).toHaveLength(1)
    expect(one.text()).toContain('Ana García')
    const none = mountUi(TaskCard, {
      props: { task: task({ assignees: [] }), draggable: false, picked: false },
    })
    expect(none.text()).toContain('Unassigned')
    const three = mountUi(TaskCard, {
      props: {
        task: task({
          assignees: [person('u1', 'A'), person('u2', 'B'), person('u3', 'C')],
        }),
        draggable: false,
        picked: false,
      },
    })
    expect(three.findAll('[data-test="task-face"]')).toHaveLength(3)
    expect(three.find('[data-test="task-more"]').exists()).toBe(false)
  })
})

async function mountPage(path = '/tasks') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/tasks', component: TasksPage }],
  })
  await router.push(path)
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(
    { render: () => h('div', [h(RouterViewStub)]) },
    { attachTo: host, global: { plugins: [createAppI18n('en'), router] } },
  )
  await flushPromises()
  return { wrapper, router }
}
const RouterViewStub = { render: () => h(TasksPage) }

describe('TasksPage', () => {
  it('opens on my tasks, takes its filters from the address, and offers internal people only', async () => {
    vi.mocked(api.v1TasksIndex).mockResolvedValue(
      reply(200, { data: [task({ dueOn: iso(-2), overdue: true })] }),
    )
    const { wrapper, router } = await mountPage()
    expect(api.v1TasksIndex).toHaveBeenLastCalledWith({ 'filter[assignee]': 'me', limit: 300 })
    expect(wrapper.get('[data-test="task-tiles"]').text()).toContain('Overdue1')
    await router.replace('/tasks?person=all&project=p1&overdue=1')
    await flushPromises()
    expect(api.v1TasksIndex).toHaveBeenLastCalledWith({
      'filter[project]': 'p1',
      'filter[overdue]': 'true',
      limit: 300,
    })
    const people = wrapper.get('[data-test="task-filter-person"]').text()
    expect(people).toContain('Bea Ruiz')
    expect(people).not.toContain('Ext Person')
    const projects = wrapper.get('[data-test="task-filter-project"]').text()
    expect(projects).toContain('Night Shift')
    expect(projects).not.toContain('Shared')
  })

  it('X2: "+ Add a task" opens the dialog with the column\'s status and me ticked; nothing is created until Save; a stale move (409) reloads and says so', async () => {
    vi.mocked(api.v1TasksIndex).mockResolvedValue(reply(200, { data: [task()] }))
    vi.mocked(api.v1TasksStore).mockResolvedValue(
      reply(201, { data: task({ id: 't9', title: 'New one', status: 'review' }) }),
    )
    const { wrapper } = await mountPage()
    await wrapper.get('[data-test="task-add-review"]').trigger('click')
    await flushPromises()
    const q = <T extends Element>(sel: string) => document.querySelector(sel) as T
    expect(q('[data-test="task-new"]')).not.toBeNull()
    expect(q('[data-test="task-new-status"]').textContent).toBe('Review')
    expect(api.v1TasksStore).not.toHaveBeenCalled()
    const me = q<HTMLElement>('[data-test="task-assignee-u1"]')
    expect(me.querySelector('input')!.checked).toBe(true)
    // Ticking Bea adds a second person.
    q<HTMLElement>('[data-test="task-assignee-u2"]').querySelector('input')!.click()
    const title = q<HTMLInputElement>('[data-test="task-title"]')
    title.value = 'New one'
    title.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-test="task-create"]').click()
    await flushPromises()
    expect(api.v1TasksStore).toHaveBeenCalledWith({
      title: 'New one',
      description: null,
      assigneeIds: ['u1', 'u2'],
      projectId: null,
      dueOn: null,
      priority: 'medium',
      status: 'review',
    })
    expect(q('[data-test="task-new"]')).toBeNull()
    expect(wrapper.text()).toContain('New one')

    vi.mocked(api.v1TasksStatus).mockResolvedValue(reply(409, {}))
    const calls = vi.mocked(api.v1TasksIndex).mock.calls.length
    const card = wrapper.get('[data-test="task-t1"] [data-test="task-open"]')
    await card.trigger('keydown', { key: ' ' })
    await card.trigger('keydown', { key: 'ArrowRight' })
    await card.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(api.v1TasksStatus).toHaveBeenCalledWith('t1', { from: 'todo', to: 'in_progress' })
    expect(vi.mocked(api.v1TasksIndex).mock.calls.length).toBe(calls + 1)
    expect(toastState.toasts[toastState.toasts.length - 1]).toMatchObject({
      tone: 'error',
      message: 'Someone moved this task meanwhile. It is now where they put it.',
    })
  })
})

describe("Home's due this week (K6)", () => {
  it('asks for my open tasks due within seven days, at most eight, and refreshes on the poll', async () => {
    vi.mocked(api.v1TasksIndex).mockResolvedValue(
      reply(200, {
        data: [
          task({
            dueOn: iso(-1),
            overdue: true,
            project: { id: 'p1', title: 'Night Shift', archived: false },
          }),
        ],
      }),
    )
    const wrapper = mountUi(DueThisWeek)
    await flushPromises()
    expect(api.v1TasksIndex).toHaveBeenCalledTimes(1)
    expect(api.v1TasksIndex).toHaveBeenCalledWith({
      'filter[assignee]': 'me',
      'filter[open]': 'true',
      'filter[dueWithin]': 7,
      limit: 8,
    })
    const row = wrapper.get('[data-test="home-due-row"]')
    expect(row.text()).toContain('Send the deck')
    expect(row.text()).toContain('Night Shift')
    expect(row.text()).toContain('Overdue by 1 d')
    expect(row.get('a').attributes('href')).toBe('/tasks?task=t1')

    vi.mocked(api.v1TasksIndex).mockResolvedValue(reply(200, { data: [] }))
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1TasksIndex).toHaveBeenCalledTimes(2)
    expect(wrapper.get('[data-test="home-due-empty"]').text()).toContain('Nothing of yours')
    await expectNoA11yViolations(wrapper.element)
    wrapper.unmount()
    // Unmounted, the poll no longer asks.
    await useNotificationsStore().refresh()
    expect(api.v1TasksIndex).toHaveBeenCalledTimes(2)
  })
})
