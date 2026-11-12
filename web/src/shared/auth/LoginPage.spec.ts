import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { createAppI18n } from '@/i18n'
import LoginPage from './LoginPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

function mountPage(locale: 'en' | 'es' = 'en') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', component: LoginPage },
      { path: '/', component: { template: '<p>home</p>' } },
      { path: '/status', component: { template: '<p>status</p>' } },
    ],
  })
  return mount(LoginPage, { global: { plugins: [createAppI18n(locale), router] } })
}

describe('LoginPage', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1AuthLoginCode).mockReset()
    vi.mocked(api.v1AuthLogin).mockReset()
  })

  it('moves from the email step to the code step', async () => {
    vi.mocked(api.v1AuthLoginCode).mockResolvedValue({
      status: 202,
      data: { data: { status: 'accepted' } },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1AuthLoginCode>>)
    const wrapper = mountPage()

    await wrapper.get('[data-test="email"]').setValue('ana@example.test')
    await wrapper.get('[data-test="email-step"]').trigger('submit')
    await flushPromises()

    expect(api.v1AuthLoginCode).toHaveBeenCalledWith({ email: 'ana@example.test' })
    expect(wrapper.find('[data-test="code-step"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="code-hint"]').text()).toBe(
      "If ana@example.test has an account, we've sent it a code. It expires in 10 minutes.",
    )
  })

  it('shows the generic error for a rejected code', async () => {
    vi.mocked(api.v1AuthLoginCode).mockResolvedValue({
      status: 202,
      data: { data: { status: 'accepted' } },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1AuthLoginCode>>)
    vi.mocked(api.v1AuthLogin).mockResolvedValue({
      status: 422,
      data: { error: { code: 'invalid_code', message: '…' } },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1AuthLogin>>)
    const wrapper = mountPage()

    await wrapper.get('[data-test="email"]').setValue('ana@example.test')
    await wrapper.get('[data-test="email-step"]').trigger('submit')
    await flushPromises()
    await wrapper.get('[data-test="code"]').setValue('123456')
    await wrapper.get('[data-test="code-step"]').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="error"]').text()).toBe(
      "That code didn't work. Check it or request a new one.",
    )
  })

  it('renders in Spanish', async () => {
    const wrapper = mountPage('es')

    expect(wrapper.get('h1').text()).toBe('Iniciar sesión')
    expect(wrapper.get('label[for="login-email"]').text()).toBe('Correo electrónico')
    expect(wrapper.get('[data-test="send-code"]').text()).toBe('Enviarme un código')
  })
})
