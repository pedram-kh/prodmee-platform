import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { Building2, ShieldCheck, UsersRound } from '@lucide/vue'
import { defineComponent, h } from 'vue'

import { createAppI18n } from '@/i18n'
import { testRouter } from '@/test/mount'
import { expectNoA11yViolations } from '@/test/axe'
import NavGroup from './NavGroup.vue'

/*
 * P4 walk fixes Z1 (Pedram, 2026-12-08): an expandable nav item. It opens by itself inside its
 * sections, remembers the person's choice in this browser (a refused storage only forgets it), and is a
 * button with aria-expanded and aria-controls.
 */
const items = [
  { to: '/admin/companies', label: 'Companies', icon: Building2, test: 'companies' },
  { to: '/admin/users', label: 'Users', icon: UsersRound, test: 'users' },
]

async function mountGroup(path = '/') {
  const router = testRouter()
  await router.push(path)
  await router.isReady()
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(
    defineComponent({
      render: () =>
        h('nav', { 'aria-label': 'Main' }, [
          h('ul', [h(NavGroup, { id: 'admin', label: 'Admin', icon: ShieldCheck, items })]),
        ]),
    }),
    { attachTo: host, global: { plugins: [createAppI18n('en'), router] } },
  )
  await flushPromises()
  return { wrapper, router }
}

const toggleOf = (w: Awaited<ReturnType<typeof mountGroup>>['wrapper']) =>
  w.get('[data-test="nav-admin"]')
const listOf = (w: Awaited<ReturnType<typeof mountGroup>>['wrapper']) =>
  w.get('[data-test="nav-admin-items"]')

beforeEach(() => localStorage.clear())
afterEach(() => vi.restoreAllMocks())

describe('NavGroup (Z1)', () => {
  it('is a button that opens and closes its sections; aria-expanded and aria-controls', async () => {
    const { wrapper } = await mountGroup('/')
    const toggle = toggleOf(wrapper)
    expect(toggle.element.tagName).toBe('BUTTON')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(toggle.attributes('aria-controls')).toBe('nav-admin-items')
    expect(listOf(wrapper).attributes('id')).toBe('nav-admin-items')
    expect(listOf(wrapper).isVisible()).toBe(false)

    expect(wrapper.get('[data-test="nav-group-chevron"]').classes()).not.toContain(
      'nav-group__chevron--open',
    )
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(listOf(wrapper).isVisible()).toBe(true)
    // The chevron turns down when open.
    expect(wrapper.get('[data-test="nav-group-chevron"]').classes()).toContain(
      'nav-group__chevron--open',
    )
    expect(
      listOf(wrapper)
        .findAll('a')
        .map((a) => a.attributes('href')),
    ).toEqual(['/admin/companies', '/admin/users'])
    await expectNoA11yViolations(wrapper.element as HTMLElement)

    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(listOf(wrapper).isVisible()).toBe(false)
  })

  it('opens by itself on any of its pages and highlights the section, also on a detail page', async () => {
    const { wrapper, router } = await mountGroup('/')
    expect(toggleOf(wrapper).attributes('aria-expanded')).toBe('false')
    await router.push('/admin/users/u1')
    await flushPromises()
    expect(toggleOf(wrapper).attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('[data-test="nav-admin-users"]').attributes('aria-current')).toBe('page')
    expect(wrapper.get('[data-test="nav-admin-companies"]').attributes('aria-current')).toBe(
      undefined,
    )
  })

  it('remembers the choice in this browser', async () => {
    const first = await mountGroup('/')
    await toggleOf(first.wrapper).trigger('click')
    expect(localStorage.getItem('prodmee.nav.admin.open')).toBe('1')
    first.wrapper.unmount()

    const again = await mountGroup('/')
    expect(toggleOf(again.wrapper).attributes('aria-expanded')).toBe('true')
    await toggleOf(again.wrapper).trigger('click')
    expect(localStorage.getItem('prodmee.nav.admin.open')).toBe('0')
  })

  it('works when the browser refuses storage', async () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('denied')
    })
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('denied')
    })
    const { wrapper } = await mountGroup('/')
    await toggleOf(wrapper).trigger('click')
    expect(toggleOf(wrapper).attributes('aria-expanded')).toBe('true')
  })
})
