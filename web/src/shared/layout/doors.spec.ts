import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { RouterView, createMemoryHistory, createRouter } from 'vue-router'
import { defineComponent, h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import { useNotificationsStore } from '@/shared/notifications/notificationsStore'
import { PmPageHeader } from '@/shared/design-system'
import { expectNoA11yViolations } from '@/test/axe'
import AppShell from './AppShell.vue'

/* P4 (content, run 1): the Content door in the shell (the writer's), and how to get there. */

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1MeProfileShow: vi.fn(),
  v1MeNotificationsUnread: vi.fn(),
  v1MeSicalaStatus: vi.fn(),
  v1MeContentSicalaStatus: vi.fn(), // P4 run 3: the writer's own Sícala on the Content door
  v1CompanySicalaStatus: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1CompanySicalaConversationsIndex: vi.fn(),
  v1MeSicalaConversationsIndex: vi.fn(),
  v1TasksCounts: vi.fn(),
  // CH-012: the Content counts, to prove they are not fetched while content is off.
  v1ContentCounts: vi.fn(),
  v1MeContentCounts: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data: unknown) => ({ status, data, headers: new Headers() }) as never
// CH-012: the writer's side is on unless a test says (`contentEnabled`).
const rosa = (writer: object | null, contentEnabled = true) =>
  ({
    id: 'u1',
    email: 'rosa@example.test',
    name: 'Rosa Vega',
    accountName: 'Rosa Vega',
    locale: 'en',
    platformRole: 'none',
    timeZone: null,
    writer,
    contentEnabled,
  }) as never
const WRITER = { id: 'w1', penName: 'R. Vega', status: 'active' }

const Page = (title: string) =>
  defineComponent({ setup: () => () => h('div', [h(PmPageHeader, { title }), h('p', title)]) })

async function mountShell(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/',
        component: AppShell,
        children: [
          { path: '', name: 'home', component: Page('Home') },
          { path: 'members', name: 'members', component: Page('Team') },
          {
            path: 'write',
            name: 'write',
            component: Page('My content'),
            meta: { door: 'content' },
          },
          {
            path: 'write/start',
            name: 'write-start',
            component: Page('Become a writer'),
            meta: { door: 'content' },
          },
          {
            path: 'write/profile',
            name: 'write-profile',
            component: Page('Writer profile'),
            meta: { door: 'content' },
          },
        ],
      },
      { path: '/login', name: 'login', component: { render: () => h('p', 'login') } },
    ],
  })
  await router.push(path)
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(
    { render: () => h(RouterView) },
    { attachTo: host, global: { plugins: [createAppI18n('en'), router] } },
  )
  await flushPromises()
  return { wrapper, router }
}

function companies(list: { id: string; name: string; role: string; contentEnabled?: boolean }[]) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: list.map((c) => ({ logo: null, contentEnabled: true, ...c })) }),
  )
}

async function openUserMenu(wrapper: Awaited<ReturnType<typeof mountShell>>['wrapper']) {
  const trigger = wrapper.get('[data-test="user-menu"]')
  ;(trigger.element as HTMLElement).focus()
  await trigger.trigger('keydown', { key: 'Enter' })
  await flushPromises()
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  vi.mocked(api.v1MeProfileShow).mockResolvedValue(reply(200, { data: { photo: null } }))
  vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(200, { data: { unread: 0 } }))
  vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(reply(200, { data: { enabled: false } }))
  vi.mocked(api.v1MeContentSicalaStatus).mockResolvedValue(reply(200, { data: { enabled: false } }))
  vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(reply(200, { data: { enabled: false } }))
  vi.mocked(api.v1TasksCounts).mockResolvedValue(reply(200, { data: { open: 0 } }))
  vi.mocked(api.v1ContentCounts).mockResolvedValue(reply(200, { data: { offers: 0 } }))
  vi.mocked(api.v1MeContentCounts).mockResolvedValue(reply(200, { data: { offers: 0 } }))
  vi.stubGlobal('matchMedia', (query: string) => ({
    matches: false,
    media: query,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
})

describe('the Content door', () => {
  it("a writer with no company: the writer's nav, Prodmee's logo, no company switcher, no door switch", async () => {
    useAuthStore().user = rosa(WRITER)
    companies([])
    const { wrapper } = await mountShell('/write')
    expect(wrapper.get('[data-test="nav-my-content"]').attributes('aria-current')).toBe('page')
    expect(wrapper.find('[data-test="nav-writer-profile"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="nav-home"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="sidebar-cobrand"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="company-switcher"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="door-switcher"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="user-menu"]').text()).toContain('Writer')
    await expectNoA11yViolations(document.body)
  })

  it('a writer in a company switches between the doors, each opening its home', async () => {
    useAuthStore().user = rosa(WRITER)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    setCompany(ACME)
    const { wrapper, router } = await mountShell('/members')
    expect(wrapper.find('[data-test="nav-team"]').exists()).toBe(true)
    await wrapper.get('[data-test="door-content"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/write')
    expect(wrapper.find('[data-test="nav-my-content"]').exists()).toBe(true)

    await wrapper.get('[data-test="door-slate"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/')
    expect(wrapper.find('[data-test="nav-home"]').exists()).toBe(true)
  })

  // CH-012 (H2a, H2b): content off.
  it('content off: no door switch, no Content item, no Become a writer, for a writer in a company', async () => {
    useAuthStore().user = rosa(WRITER, false)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner', contentEnabled: false }])
    setCompany(ACME)
    const { wrapper } = await mountShell('/members')
    expect(wrapper.find('[data-test="nav-team"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="door-switcher"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="nav-content"]').exists()).toBe(false)
    await openUserMenu(wrapper)
    expect(document.querySelector('[data-test="menu-writer"]')).toBeNull()
    // The notifications poll refreshes the badges: not the Content ones while content is off.
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1ContentCounts).not.toHaveBeenCalled()
    expect(api.v1MeContentCounts).not.toHaveBeenCalled()
  })

  it('content on: the counts are fetched (the check above is not empty)', async () => {
    useAuthStore().user = rosa(WRITER, true)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    setCompany(ACME)
    await mountShell('/members')
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1ContentCounts).toHaveBeenCalled()
    expect(api.v1MeContentCounts).toHaveBeenCalled()
  })

  it('a company kept out: no Content item for it, while the writer keeps the door (P1 = C)', async () => {
    useAuthStore().user = rosa(WRITER, true)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner', contentEnabled: false }])
    setCompany(ACME)
    const { wrapper } = await mountShell('/members')
    expect(wrapper.find('[data-test="nav-content"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="door-content"]').exists()).toBe(true)
  })

  it('a producer without the persona: Content in the Slate nav, Become a writer in the user menu', async () => {
    useAuthStore().user = rosa(null)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    setCompany(ACME)
    const { wrapper, router } = await mountShell('/members')
    expect(wrapper.get('[data-test="nav-content"]').attributes('href')).toBe('/content')
    expect(wrapper.find('[data-test="door-switcher"]').exists()).toBe(false)
    await openUserMenu(wrapper)
    const item = document.querySelector('[data-test="menu-writer"]') as HTMLElement
    expect(item.textContent).toContain('Become a writer')
    item.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('write-start')
    // On Become a writer, the way back to the door they have.
    expect(wrapper.find('[data-test="door-slate"]').exists()).toBe(true)
  })

  it('a writer has no Become a writer item', async () => {
    useAuthStore().user = rosa(WRITER)
    companies([])
    const { wrapper } = await mountShell('/write')
    await openUserMenu(wrapper)
    expect(document.querySelector('[data-test="menu-writer"]')).toBeNull()
  })
})
