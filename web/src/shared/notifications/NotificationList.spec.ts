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

// P2-02 half 2 walk G4: co-production notifications open in the recipient's own company.
describe('NotificationList: co-production', () => {
  const coprod = (type: string) => ({
    ...added('owner'),
    id: 'n3',
    type,
    company: { id: 'owner', name: 'Acme Films' },
    data: { project: 'p1', company: 'mine' },
  })
  const member = (company: ReturnType<typeof useCompanyStore>) => {
    company.companies = [
      { id: 'mine', name: 'Gamma Pictures', role: 'owner' },
      { id: 'other', name: 'Other', role: 'owner' },
    ] as never
    company.select('other')
  }

  it("opens the project in the recipient's own company, not the company it is about", async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(200, { data: { id: 'p1' } }))
    const company = useCompanyStore()
    member(company)
    const { wrapper, router } = mountList([coprod('coproduction_accepted')])

    await wrapper.get('[data-test="notification-coproduction_accepted"]').trigger('click')
    await flushPromises()

    expect(api.v1ProjectsShow).toHaveBeenCalledWith('p1', { headers: { 'X-Company': 'mine' } })
    expect(router.currentRoute.value.path).toBe('/projects/p1')
    expect(company.activeId).toBe('mine')
  })

  it('an invitation (the project not yet visible) opens the board of that company', async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(404))
    const company = useCompanyStore()
    member(company)
    const { wrapper, router } = mountList([coprod('coproduction_invited')])

    await wrapper.get('[data-test="notification-coproduction_invited"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/slate')
    expect(company.activeId).toBe('mine')
  })

  it('a company the person is no longer in leads to the notifications page', async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(403))
    const company = useCompanyStore()
    company.select('other')
    const { wrapper, router } = mountList([coprod('coproduction_removed')])

    await wrapper.get('[data-test="notification-coproduction_removed"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/notifications')
    expect(company.activeId).toBe('other')
  })

  it('a request that fails (status 0) is handled: the notifications page, nothing thrown', async () => {
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(0))
    const company = useCompanyStore()
    company.select('other')
    const { wrapper, router } = mountList([coprod('coproduction_left')])

    await wrapper.get('[data-test="notification-coproduction_left"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/notifications')
  })
})
