import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import ContentUnavailablePage from './ContentUnavailablePage.vue'

vi.mock('@/api/generated/prodmee', async (importOriginal) => ({
  ...(await importOriginal<typeof api>()),
  v1AuthLogout: vi.fn(),
}))

/*
 * CH-012 (H2b): a writer-only person while `content.enabled` is off: one plain page, in English and
 * Spanish, with sign out.
 */
// A router with the sign-in page by name, as sign out goes there (the shared test router has none).
function pageRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: { render: () => h('p', 'login') } },
      { path: '/:any(.*)*', component: { render: () => null } },
    ],
  })
}

async function mountPage(locale: 'en' | 'es') {
  const router = pageRouter()
  await router.push('/')
  await router.isReady()
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(ContentUnavailablePage, {
    attachTo: host,
    global: { plugins: [createAppI18n(locale), router] },
  })
  await flushPromises()
  return { wrapper, router }
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  vi.clearAllMocks()
  vi.mocked(api.v1AuthLogout).mockResolvedValue({
    status: 204,
    data: undefined,
    headers: new Headers(),
  } as never)
})

describe('ContentUnavailablePage', () => {
  it('says the Content door is not available yet, with sign out (EN)', async () => {
    const { wrapper } = await mountPage('en')
    expect(wrapper.text()).toContain('The Content door is not available yet')
    expect(wrapper.get('[data-test="content-unavailable-signout"]').text()).toBe('Sign out')
    await expectNoA11yViolations(document.body)
  })

  it('in Spanish', async () => {
    const { wrapper } = await mountPage('es')
    expect(wrapper.text()).toContain('La puerta de Contenido aún no está disponible')
  })

  it('signs out to the sign-in page', async () => {
    const { wrapper, router } = await mountPage('en')
    await wrapper.get('[data-test="content-unavailable-signout"]').trigger('click')
    await flushPromises()
    expect(api.v1AuthLogout).toHaveBeenCalledOnce()
    expect(router.currentRoute.value.name).toBe('login')
  })
})
