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
import TasksPage from './TasksPage.vue'
import { daysUntil, dueLabel } from './tasks'

/* CH-010 Part A: the tasks door on the web (T2, T3a, T3b, T3d; K6). */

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
    assignee: { id: 'u1', name: 'Ana García', photo: null },
    assigneeHasAccess: true,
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

  it('shows the four columns with counts, quick-adds into a column, and has no axe violations', async () => {
    const wrapper = mountUi(TaskBoard, { props: { tasks, adding: false } })
    expect(wrapper.get('[data-test="task-count-todo"]').text()).toBe('1')
    expect(wrapper.get('[data-test="task-count-in_progress"]').text()).toBe('0')
    expect(wrapper.get('[data-test="task-count-review"]').text()).toBe('1')
    expect(wrapper.get('[data-test="task-count-done"]').text()).toBe('1')
    await wrapper.get('[data-test="task-add-review"]').setValue('  Call the lab  ')
    await wrapper.get('[data-test="task-add-review"]').trigger('submit')
    await wrapper.get('[data-test="task-column-review"] form').trigger('submit')
    expect(wrapper.emitted('quickAdd')).toEqual([['review', 'Call the lab']])
    await expectNoA11yViolations(wrapper.element)
  })

  it('moves a card with the keyboard (Space, arrows, Space), announcing each step', async () => {
    const wrapper = mountUi(TaskBoard, { props: { tasks, adding: false } })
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

  it('quick add assigns the task to me; a stale move (409) reloads and says so', async () => {
    vi.mocked(api.v1TasksIndex).mockResolvedValue(reply(200, { data: [task()] }))
    vi.mocked(api.v1TasksStore).mockResolvedValue(
      reply(201, { data: task({ id: 't9', title: 'New one' }) }),
    )
    const { wrapper } = await mountPage()
    await wrapper.get('[data-test="task-add-todo"]').setValue('New one')
    await wrapper.get('[data-test="task-column-todo"] form').trigger('submit')
    await flushPromises()
    expect(api.v1TasksStore).toHaveBeenCalledWith({
      title: 'New one',
      status: 'todo',
      assigneeId: 'u1',
      projectId: null,
    })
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
