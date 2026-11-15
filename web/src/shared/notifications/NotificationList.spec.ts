import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h, type Component } from 'vue'

import * as api from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import { mountUi } from '@/test/mount'
import NotificationList from './NotificationList.vue'

vi.mock('@/api/generated/prodmee', () => ({ v1ProjectsShow: vi.fn() }))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const added = (company = 'c2') => ({
  id: 'n1',
  type: 'added_to_project',
  read: false,
  createdAt: new Date().toISOString(),
  actor: { id: 'u2', name: 'Lucía Pérez' },
  company: { id: company, name: 'Acme Films' },
  data: { project: 'p1' },
})

function mountList(items: unknown[]) {
  const read: string[] = []
  let navigated = 0
  const wrapper = mountUi({
    render: () =>
      h(NotificationList as Component, {
        items,
        onRead: (id: string) => read.push(id),
        onNavigated: () => (navigated += 1),
      }),
  })
  const router = wrapper.vm.$router
  return { wrapper, router, read, navigated: () => navigated }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

// P2-02 review R2: "added you to a project" opens the project when it can still be seen.
describe('NotificationList: added_to_project', () => {
  it("opens the project, asked in the notification's own company, and makes that company active", async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(200, { data: { id: 'p1' } }))
    const company = useCompanyStore()
    company.select('c1')
    const { wrapper, router, read, navigated } = mountList([added('c2')])

    await wrapper.get('[data-test="notification-added_to_project"]').trigger('click')
    await flushPromises()

    expect(api.v1ProjectsShow).toHaveBeenCalledWith('p1', { headers: { 'X-Company': 'c2' } })
    expect(read).toEqual(['n1'])
    expect(router.currentRoute.value.path).toBe('/projects/p1')
    expect(company.activeId).toBe('c2')
    expect(navigated()).toBe(1)
  })

  it('leads to the notifications page when the project can no longer be seen, and keeps the company', async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(404))
    const company = useCompanyStore()
    company.select('c1')
    const { wrapper, router } = mountList([added('c2')])

    await wrapper.get('[data-test="notification-added_to_project"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/notifications')
    expect(company.activeId).toBe('c1')
  })

  it('another kind of notification is only marked read', async () => {
    const { wrapper, router, read, navigated } = mountList([
      { ...added(), id: 'n2', type: 'role_changed', data: { role: 'admin' } },
    ])
    await wrapper.get('[data-test="notification-role_changed"]').trigger('click')
    await flushPromises()

    expect(api.v1ProjectsShow).not.toHaveBeenCalled()
    expect(read).toEqual(['n2'])
    expect(router.currentRoute.value.path).toBe('/')
    expect(navigated()).toBe(0)
  })
})
