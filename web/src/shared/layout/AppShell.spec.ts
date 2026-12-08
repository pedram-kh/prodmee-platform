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
import { useSicalaStore } from '@/shared/sicala/sicalaStore'
import { PmPageHeader } from '@/shared/design-system'
import { expectNoA11yViolations } from '@/test/axe'
import AppShell from './AppShell.vue'
import DoorSwitcher from './DoorSwitcher.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1MeProfileShow: vi.fn(),
  v1MeNotificationsUnread: vi.fn(),
  v1MeSicalaStatus: vi
    .fn()
    .mockResolvedValue({ status: 200, data: { data: { enabled: false } }, headers: new Headers() }),
  // P4 run 3: the writer's own Sícala on the Content door.
  v1MeContentSicalaStatus: vi
    .fn()
    .mockResolvedValue({ status: 200, data: { data: { enabled: false } }, headers: new Headers() }),
  v1CompanySicalaStatus: vi
    .fn()
    .mockResolvedValue({ status: 200, data: { data: { enabled: false } }, headers: new Headers() }),
  v1MeUpdate: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1CompanySicalaConversationsIndex: vi.fn(),
  v1MeSicalaConversationsIndex: vi.fn(),
  v1TasksCounts: vi.fn(),
  v1ContentCounts: vi.fn(),
  v1MeContentCounts: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const ana = {
  id: 'u1',
  email: 'ana@example.test',
  name: 'Ana García',
  accountName: 'Ana García',
  locale: 'en' as const,
  platformRole: 'none' as const,
  timeZone: null,
  // P4: no writer persona (the API sends null; the generated client types the field as a string).
  writer: null,
  contentEnabled: true,
}

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

function companies(list: { id: string; name: string; role: string; contentEnabled?: boolean }[]) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    // CH-012: the company's Content is on unless a test says (`contentEnabled`).
    reply(200, { data: list.map((c) => ({ logo: null, contentEnabled: true, ...c })) }),
  )
}

/** Your own profile, loaded by the shell for the sidebar photo (P1-04). */
function myProfile(photo: { sm: string; lg: string } | null = null) {
  vi.mocked(api.v1MeProfileShow).mockResolvedValue(reply(200, { data: { photo } }))
}

function phone(on: boolean) {
  vi.stubGlobal('matchMedia', (query: string) => ({
    matches: on && query === '(max-width: 760px)',
    media: query,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
}

const Page = defineComponent({
  setup: () => () =>
    h('div', [
      h(PmPageHeader, { title: 'Team' }),
      h('p', 'Page body'),
      h('a', { href: '/x', id: 'later' }, 'later'),
    ]),
})

async function mountShell(path = '/members') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/',
        component: AppShell,
        children: [
          { path: '', name: 'home', component: Page },
          { path: 'members', name: 'members', component: Page },
          { path: 'admin/:rest(.*)*', component: Page },
          { path: 'write/:rest(.*)*', component: Page, meta: { door: 'content' } },
        ],
      },
      { path: '/login', name: 'login', component: { render: () => h('p', 'login') } },
      { path: '/status', name: 'status', component: { render: () => h('p', 'status') } },
    ],
  })
  await router.push(path)
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(
    { render: () => h(RouterView) },
    {
      attachTo: host,
      global: { plugins: [createAppI18n('en'), router] },
    },
  )
  await flushPromises()
  return { wrapper, router }
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  useAuthStore().user = { ...ana }
  vi.clearAllMocks()
  myProfile()
  vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(200, { data: { unread: 0 } }))
  phone(false)
})

describe('DoorSwitcher', () => {
  it('renders nothing with one door and lists the other doors with two', async () => {
    const one = mount(DoorSwitcher, {
      props: { doors: ['slate'], current: 'slate' },
      global: { plugins: [createAppI18n('en')] },
    })
    expect(one.find('[data-test="door-switcher"]').exists()).toBe(false)
    expect(one.html()).toBe('<!--v-if-->')

    const two = mount(DoorSwitcher, {
      props: { doors: ['slate', 'content'], current: 'slate' },
      global: { plugins: [createAppI18n('en')] },
    })
    expect(two.findAll('button').map((b) => b.text())).toEqual(['Switch to Content'])
  })
})

describe('AppShell', () => {
  it('shows the logo, the company switcher, the user and only the nav that exists, with no door switch', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    myProfile({ sm: 'http://files.test/sm.webp', lg: 'http://files.test/lg.webp' })
    const { wrapper } = await mountShell()

    // With a company: its name at the head, "Powered by Prodmee" at the bottom, directly above
    // "System status" (P1-07 walk F1).
    expect(wrapper.get('[data-test="sidebar-cobrand"]').text()).toBe('Acme Films')
    const bottom = wrapper.get('.sb__bottom')
    expect(bottom.get('[data-test="powered-by"] img').attributes('alt')).toBe('Prodmee')
    expect(bottom.element.firstElementChild?.getAttribute('data-test')).toBe('powered-by')
    expect(bottom.element.lastElementChild?.getAttribute('href')).toBe('/status')
    expect(wrapper.get('[data-test="company-switcher"]').text()).toContain('Acme Films · Owner')
    expect(wrapper.get('[data-test="user-menu"]').text()).toContain('Ana García')
    expect(wrapper.get('[data-test="user-menu"]').text()).toContain('Owner')
    // P1-04: My profile for everyone; Settings for owners and admins. P1-05: Activity too.
    // P1-06: Sícala settings for owners and admins. P2-01: the Slate's Board and Projects.
    // P2-04: Sales for the company's own people. CH-007 F4: Board, Projects and Greenlight are one
    // item, Slate (its page has the tabs), opening the Board.
    expect(wrapper.findAll('nav[aria-label="Main navigation"] a').map((a) => a.text())).toEqual([
      'Home',
      'Slate',
      // CH-010 P7 = A: Tasks and Calendar after Slate (owners, admins and members; never an
      // external, below).
      'Tasks',
      'Calendar',
      'Sales',
      // P4: Content after Sales (owners, admins and members; never an external, below).
      'Content',
      'Team',
      'Activity',
      'Sícala',
      'My profile',
      'Settings',
    ])
    // P1-04: your photo in the user row.
    expect(
      wrapper.get('[data-test="user-menu"] [data-test="avatar-photo"]').attributes('src'),
    ).toBe('http://files.test/sm.webp')
    expect(wrapper.get('[data-test="nav-team"]').attributes('aria-current')).toBe('page')
    expect(wrapper.get('[data-test="nav-slate"]').attributes('href')).toBe('/slate')
    expect(wrapper.get('[data-test="nav-slate"]').attributes('aria-current')).toBeUndefined()
    expect(wrapper.find('[data-test="door-switcher"]').exists()).toBe(false)
    // The page header renders in the shell's header bar.
    expect(document.querySelector('.shell__header h1')?.textContent).toBe('Team')
    await expectNoA11yViolations(document.body)
  })

  it('shows the Admin items only to a platform admin (P1-07, D2; P4 run 2 W3)', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'member' }])
    const { wrapper } = await mountShell()
    expect(wrapper.find('[data-test="nav-admin"]').exists()).toBe(false)
    expect(wrapper.find('[data-test^="nav-admin-"]').exists()).toBe(false)
    wrapper.unmount()

    useAuthStore().user = { ...ana, platformRole: 'admin' }
    const admin = await mountShell()
    // The seven sections, each at its own address (P4 run 3, V4a: Content lists after Stories, by
    // Pedram's ruling of 2026-12-07). P4 walk fixes Z1 (Pedram's ruling of 2026-12-08): "Admin" is a
    // nav item that expands them (closed outside the console until opened), no longer a heading.
    const toggle = admin.wrapper.get('[data-test="nav-admin"]')
    expect(toggle.text()).toBe('Admin')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    const items = admin.wrapper.get('[data-test="nav-admin-items"]').findAll('a')
    expect(items.map((a) => [a.text(), a.attributes('href')])).toEqual([
      ['Companies', '/admin/companies'],
      ['Users', '/admin/users'],
      ['Usage', '/admin/usage'],
      ['Flags', '/admin/flags'],
      ['Activity', '/admin/activity'],
      ['Stories', '/admin/stories'],
      ['Content lists', '/admin/content-lists'],
    ])
    expect(toggle.attributes('aria-controls')).toBe(
      admin.wrapper.get('[data-test="nav-admin-items"]').attributes('id'),
    )
    await expectNoA11yViolations(document.body)
  })

  it("highlights an admin section's item on its detail pages, whatever link led there", async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'member' }])
    useAuthStore().user = { ...ana, platformRole: 'admin' }
    const { wrapper, router } = await mountShell()
    await router.push('/admin/companies/c1')
    await flushPromises()
    const current = wrapper.findAll('[data-test^="nav-admin-"][aria-current="page"]')
    expect(current.map((a) => a.attributes('data-test'))).toEqual(['nav-admin-companies'])
    expect(wrapper.get('[data-test="nav-admin-usage"]').classes()).not.toContain(
      'nav__item--active',
    )
  })

  it('the phone drawer carries the same Admin item and sections (P4 run 2 W3; walk fixes Z1)', async () => {
    phone(true)
    companies([{ id: ACME, name: 'Acme Films', role: 'member' }])
    useAuthStore().user = { ...ana, platformRole: 'admin' }
    const { wrapper } = await mountShell()
    await wrapper.get('[data-test="menu-button"]').trigger('click')
    await flushPromises()
    const drawer = document.querySelector('[data-test="drawer"]')!
    // Z1: the same expandable item in the drawer.
    ;(drawer.querySelector('[data-test="nav-admin"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(drawer.querySelector('[data-test="nav-admin"]')?.getAttribute('aria-expanded')).toBe(
      'true',
    )
    expect(
      [...drawer.querySelectorAll('[data-test="nav-admin-items"] a')].map((a) =>
        a.getAttribute('href'),
      ),
    ).toEqual([
      '/admin/companies',
      '/admin/users',
      '/admin/usage',
      '/admin/flags',
      '/admin/activity',
      '/admin/stories',
      '/admin/content-lists', // P4 run 3 (V4a)
    ])
  })

  it('hides Team from an external, and shows no company switcher without a company', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'external' }])
    const external = await mountShell('/')
    // P2-01 (P7 = A): an external has the Slate door, no Board: Slate opens the List (CH-007 F4).
    expect(
      external.wrapper.findAll('nav[aria-label="Main navigation"] a').map((a) => a.text()),
    ).toEqual(['Home', 'Slate', 'My profile'])
    expect(external.wrapper.get('[data-test="nav-slate"]').attributes('href')).toBe('/projects')
    external.wrapper.unmount()

    setActivePinia(createPinia())
    useAuthStore().user = { ...ana }
    companies([])
    const none = await mountShell('/')
    expect(none.wrapper.find('[data-test="company-switcher"]').exists()).toBe(false)
    expect(
      none.wrapper.findAll('nav[aria-label="Main navigation"] a').map((a) => a.text()),
    ).toEqual(['Home', 'My profile'])
  })

  it('the user menu shows the email, switches language and signs out from the keyboard', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    setCompany(ACME)
    vi.mocked(api.v1MeUpdate).mockResolvedValue(reply(200, { data: { ...ana, locale: 'es' } }))
    vi.mocked(api.v1AuthLogout).mockResolvedValue(reply(204, undefined))
    const { wrapper, router } = await mountShell()

    const trigger = wrapper.get('[data-test="user-menu"]')
    ;(trigger.element as HTMLElement).focus()
    await trigger.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(document.querySelector('[role="menu"]')?.textContent).toContain('ana@example.test')
    ;(document.querySelector('[data-test="menu-locale:es"]') as HTMLElement).dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
    )
    await flushPromises()
    expect(api.v1MeUpdate).toHaveBeenCalledWith({ locale: 'es' })
    expect(wrapper.get('[data-test="nav-home"]').text()).toBe('Inicio')

    await trigger.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    ;(document.querySelector('[data-test="menu-signout"]') as HTMLElement).dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
    )
    await flushPromises()
    expect(api.v1AuthLogout).toHaveBeenCalledOnce()
    expect(localStorage.getItem('prodmee.company')).toBeNull()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('the phone drawer opens from the menu button, traps focus, closes on Escape and on navigation', async () => {
    phone(true)
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    const { wrapper, router } = await mountShell('/')

    expect(wrapper.find('[data-test="sidebar"]').exists()).toBe(false)
    const button = wrapper.get('[data-test="menu-button"]')
    expect(button.attributes('aria-expanded')).toBe('false')
    ;(button.element as HTMLElement).focus()
    await button.trigger('click')
    await flushPromises()

    const drawer = () => document.querySelector('[data-test="drawer"]')
    expect(drawer()).not.toBeNull()
    expect(drawer()?.getAttribute('role')).toBe('dialog')
    expect(drawer()?.contains(document.activeElement)).toBe(true)
    expect(button.attributes('aria-expanded')).toBe('true')

    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
    )
    await flushPromises()
    expect(drawer()).toBeNull()
    await vi.waitFor(() => expect(document.activeElement).toBe(button.element))

    await button.trigger('click')
    await flushPromises()
    await router.push('/members')
    await flushPromises()
    expect(drawer()).toBeNull()
  })

  it('the skip link moves focus to the main content', async () => {
    companies([])
    const { wrapper } = await mountShell('/')
    const skip = wrapper.get('[data-test="skip-link"]')
    expect(skip.text()).toBe('Skip to content')
    await skip.trigger('click')
    expect(document.activeElement?.id).toBe('content')
  })

  it('choosing a company in the sidebar stores it and updates the user row', async () => {
    companies([
      { id: ACME, name: 'Acme Films', role: 'owner' },
      { id: '0192f0c8-0000-7000-8000-00000000000b', name: 'Beta Studio', role: 'external' },
    ])
    const { wrapper } = await mountShell('/')
    await wrapper
      .get('[data-test="company-switcher"]')
      .setValue('0192f0c8-0000-7000-8000-00000000000b')
    expect(localStorage.getItem('prodmee.company')).toBe('0192f0c8-0000-7000-8000-00000000000b')
    expect(wrapper.get('[data-test="user-menu"]').text()).toContain('External')
    expect(wrapper.findAll('nav[aria-label="Main navigation"] a').map((a) => a.text())).toEqual([
      'Home',
      'Slate',
      'My profile',
    ])
  })

  it('with several companies and none chosen, the switcher asks to choose one (TD-025)', async () => {
    companies([
      { id: ACME, name: 'Acme Films', role: 'owner' },
      { id: '0192f0c8-0000-7000-8000-00000000000b', name: 'Beta Studio', role: 'member' },
    ])
    const { wrapper } = await mountShell('/')
    const select = wrapper.get('[data-test="company-switcher"]')
    expect((select.element as HTMLSelectElement).selectedOptions[0]?.textContent).toBe(
      'Choose a company',
    )
    expect(select.text()).not.toContain('—')
  })

  it('shows the Sícala launcher only where Sícala is on (D11)', async () => {
    const status = (enabled: boolean) =>
      ({ status: 200, data: { data: { enabled } }, headers: new Headers() }) as never
    vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(status(true))
    vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(status(true))
    const { wrapper } = await mountShell()
    await flushPromises()
    expect(wrapper.find('[data-test="sicala-launcher"]').exists()).toBe(true)
    wrapper.unmount()

    vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(status(false))
    vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(status(false))
    setActivePinia(createPinia())
    useAuthStore().user = { ...ana }
    const off = await mountShell()
    await flushPromises()
    expect(useSicalaStore().available).toBe(false)
    expect(off.wrapper.find('[data-test="sicala-launcher"]').exists()).toBe(false)
  })

  // CH-007 F9 (Pedram 2026-11-30, replacing P1-07 P13 = B): the page keeps its width with Sícala open.
  it('does not narrow the page while Sícala is open on desktop', async () => {
    const status = {
      status: 200,
      data: { data: { enabled: true } },
      headers: new Headers(),
    } as never
    vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(status)
    vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(status)
    const none = { status: 200, data: { data: [] }, headers: new Headers() } as never
    vi.mocked(api.v1CompanySicalaConversationsIndex).mockResolvedValue(none)
    vi.mocked(api.v1MeSicalaConversationsIndex).mockResolvedValue(none)
    const { wrapper } = await mountShell()
    await flushPromises()
    useSicalaStore().open = true
    await flushPromises()
    const main = wrapper.get('[data-test="shell-main"]')
    expect(main.classes()).toEqual(['shell__main'])
    expect((main.element as HTMLElement).style.marginRight).toBe('')
  })

  // CH-010 K6: the Tasks badge loads with the page and refreshes on the notifications poll only.
  it('shows my open tasks on the Tasks item, refreshed on the notifications poll, never for an external', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'member' }])
    vi.mocked(api.v1TasksCounts).mockResolvedValue(reply(200, { data: { open: 3, overdue: 1 } }))
    const { wrapper } = await mountShell()
    await flushPromises()
    expect(api.v1TasksCounts).toHaveBeenCalledTimes(1)
    const badge = wrapper.get('[data-test="nav-tasks-badge"]')
    expect(badge.text()).toBe('3')
    expect(badge.attributes('aria-label')).toBe('3 open tasks')
    vi.mocked(api.v1TasksCounts).mockResolvedValue(reply(200, { data: { open: 120, overdue: 0 } }))
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1TasksCounts).toHaveBeenCalledTimes(2)
    expect(wrapper.get('[data-test="nav-tasks-badge"]').text()).toBe('99+')
    wrapper.unmount()

    setActivePinia(createPinia())
    useAuthStore().user = { ...ana }
    vi.mocked(api.v1TasksCounts).mockClear()
    companies([{ id: ACME, name: 'Acme Films', role: 'external' }])
    const external = await mountShell('/')
    await flushPromises()
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1TasksCounts).not.toHaveBeenCalled()
    expect(external.wrapper.find('[data-test="nav-tasks"]').exists()).toBe(false)
  })

  // P4 run 2: the Content badges, refreshed the same way as the Tasks one.
  it("shows the company's offers waiting for it on Content, never for an external", async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'owner' }])
    vi.mocked(api.v1ContentCounts).mockResolvedValue(
      reply(200, { data: { offers: 2, requests: 0 } }),
    )
    const { wrapper } = await mountShell()
    await flushPromises()
    const badge = wrapper.get('[data-test="nav-content-badge"]')
    expect(badge.text()).toBe('2')
    expect(badge.attributes('aria-label')).toBe('2 offers waiting for an answer')
    vi.mocked(api.v1ContentCounts).mockResolvedValue(
      reply(200, { data: { offers: 0, requests: 0 } }),
    )
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(wrapper.find('[data-test="nav-content-badge"]').exists()).toBe(false)
    // No writer persona: the writer's counts are never asked.
    expect(api.v1MeContentCounts).not.toHaveBeenCalled()
    wrapper.unmount()

    setActivePinia(createPinia())
    useAuthStore().user = { ...ana }
    vi.mocked(api.v1ContentCounts).mockClear()
    companies([{ id: ACME, name: 'Acme Films', role: 'external' }])
    await mountShell('/')
    await useNotificationsStore().refresh()
    await flushPromises()
    expect(api.v1ContentCounts).not.toHaveBeenCalled()
  })

  it("a writer's Offers item, between My content and My profile, with its badge", async () => {
    companies([])
    useAuthStore().user = {
      ...ana,
      writer: { id: 'w1', penName: 'R. Vega', status: 'active' },
    } as never
    vi.mocked(api.v1MeContentCounts).mockResolvedValue(
      reply(200, { data: { offers: 1, requests: 3 } }),
    )
    const { wrapper } = await mountShell('/write/offers')
    await flushPromises()
    const items = wrapper.findAll('nav[aria-label="Main navigation"] a')
    expect(items.map((a) => a.attributes('data-test'))).toEqual([
      'nav-my-content',
      'nav-offers',
      'nav-writer-profile',
    ])
    expect(wrapper.get('[data-test="nav-offers"]').attributes('aria-current')).toBe('page')
    expect(wrapper.get('[data-test="nav-my-content"]').attributes('aria-current')).toBeUndefined()
    expect(wrapper.get('[data-test="nav-offers-badge"]').text()).toBe('1')
  })

  // CH-010 P3 = A: an empty time zone is filled from the browser, once; a set one is left alone.
  it('fills an empty time zone from the browser and leaves a chosen one alone', async () => {
    companies([{ id: ACME, name: 'Acme Films', role: 'member' }])
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone
    vi.mocked(api.v1MeUpdate).mockResolvedValue(reply(200, { data: { ...ana, timeZone: zone } }))
    const first = await mountShell()
    await flushPromises()
    expect(api.v1MeUpdate).toHaveBeenCalledTimes(1)
    expect(api.v1MeUpdate).toHaveBeenCalledWith({ timeZone: zone })
    expect(useAuthStore().user?.timeZone).toBe(zone)
    first.wrapper.unmount()

    setActivePinia(createPinia())
    useAuthStore().user = { ...ana, timeZone: 'America/Mexico_City' }
    vi.mocked(api.v1MeUpdate).mockClear()
    await mountShell()
    await flushPromises()
    expect(api.v1MeUpdate).not.toHaveBeenCalled()
  })
})
