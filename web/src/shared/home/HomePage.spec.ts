import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import HomePage from './HomePage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
}))

const ana = {
  id: '0192f0c8-0000-7000-8000-000000000001',
  email: 'ana@example.test',
  name: 'Ana',
  locale: 'en' as const,
  platformRole: 'none' as const,
}

function mountHome() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: HomePage },
      { path: '/login', name: 'login', component: { template: '<p>login</p>' } },
      { path: '/status', component: { template: '<p>status</p>' } },
    ],
  })
  const wrapper = mount(HomePage, { global: { plugins: [createAppI18n('en'), router] } })
  return { wrapper, router }
}

describe('HomePage', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    setToken('uuid|prodmee_t')
    useAuthStore().user = ana
    vi.mocked(api.v1MeUpdate).mockReset()
    vi.mocked(api.v1AuthLogout).mockReset()
  })

  it('greets the user and saves a language change', async () => {
    vi.mocked(api.v1MeUpdate).mockResolvedValue({
      status: 200,
      data: { data: { ...ana, locale: 'es' } },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeUpdate>>)
    const { wrapper } = mountHome()

    expect(wrapper.get('[data-test="greeting"]').text()).toBe('Hello, Ana')

    await wrapper.get('[data-test="locale-es"]').trigger('click')
    await flushPromises()

    expect(api.v1MeUpdate).toHaveBeenCalledWith({ locale: 'es' })
    expect(wrapper.get('[data-test="greeting"]').text()).toBe('Hola, Ana')
    expect(useAuthStore().user?.locale).toBe('es')
  })

  it('signs out', async () => {
    vi.mocked(api.v1AuthLogout).mockResolvedValue({
      status: 204,
      data: undefined,
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1AuthLogout>>)
    const { wrapper, router } = mountHome()
    await router.push('/')

    await wrapper.get('[data-test="sign-out"]').trigger('click')
    await flushPromises()

    expect(api.v1AuthLogout).toHaveBeenCalledOnce()
    expect(useAuthStore().isSignedIn).toBe(false)
    expect(router.currentRoute.value.name).toBe('login')
  })
})
