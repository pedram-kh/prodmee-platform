import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import LoginPage from './LoginPage.vue'
import SignupPage from './SignupPage.vue'
import { useAuthStore } from './authStore'

/* P4 (P1 = A): a writer creates an account at /signup; Sign in links there only while it is open. */

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthOptions: vi.fn(),
  v1AuthSignup: vi.fn(),
  v1AuthSignupVerify: vi.fn(),
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const options = (signup: boolean, fixedCode = false) => reply(200, { data: { fixedCode, signup } })

function mountAt(component: object, path: string, locale: 'en' | 'es' = 'en') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: LoginPage },
      { path: '/signup', name: 'signup', component: SignupPage },
      { path: '/write', name: 'write', component: { template: '<p>mine</p>' } },
      { path: '/', component: { template: '<p>home</p>' } },
    ],
  })
  void router.push(path)
  return {
    router,
    wrapper: mount(component, {
      attachTo: document.body,
      global: { plugins: [createAppI18n(locale), router] },
    }),
  }
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

describe('Sign up', () => {
  it('closed: a short notice and the way to Sign in, no form (EN and ES)', async () => {
    vi.mocked(api.v1AuthOptions).mockResolvedValue(options(false))
    const { wrapper } = mountAt(SignupPage, '/signup')
    await flushPromises()
    expect(wrapper.get('[data-test="signup-closed"]').text()).toContain('Sign-up is closed')
    expect(wrapper.find('[data-test="signup-email-step"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="signup-to-login"]').exists()).toBe(true)

    const es = mountAt(SignupPage, '/signup', 'es').wrapper
    await flushPromises()
    expect(es.get('[data-test="signup-closed"]').text()).toContain('El registro está cerrado')
  })

  it('open: email, then code + name + pen name, then signed in on My content', async () => {
    vi.mocked(api.v1AuthOptions).mockResolvedValue(options(true))
    vi.mocked(api.v1AuthSignup).mockResolvedValue(reply(202, { data: { status: 'accepted' } }))
    vi.mocked(api.v1AuthSignupVerify).mockResolvedValue(
      reply(201, {
        data: {
          token: 'uuid|prodmee_new',
          user: { id: 'u9', name: 'Rosa', email: 'r@x.test', writer: { id: 'w1' } },
        },
      }),
    )
    const { wrapper, router } = mountAt(SignupPage, '/signup')
    await flushPromises()
    expect(wrapper.find('[data-test="staging-marker"]').exists()).toBe(false)
    await expectNoA11yViolations(document.body)

    await wrapper.get('[data-test="signup-email"]').setValue(' r@x.test ')
    await wrapper.get('[data-test="signup-email-step"]').trigger('submit')
    await flushPromises()
    expect(api.v1AuthSignup).toHaveBeenCalledWith({ email: 'r@x.test', locale: 'en' })
    expect(wrapper.get('[data-test="signup-code-hint"]').text()).toContain('r@x.test')

    const create = () => wrapper.get('[data-test="signup-create"]')
    await wrapper.get('[data-test="signup-code"]').setValue('123 456')
    await wrapper.get('[data-test="signup-name"]').setValue('Rosa')
    expect(create().attributes('disabled')).toBeDefined()
    await wrapper.get('[data-test="signup-pen-name"]').setValue('R. Vega')
    expect(create().attributes('disabled')).toBeUndefined()
    await wrapper.get('[data-test="signup-code-step"]').trigger('submit')
    await flushPromises()
    expect(api.v1AuthSignupVerify).toHaveBeenCalledWith({
      email: 'r@x.test',
      code: '123456',
      name: 'Rosa',
      penName: 'R. Vega',
      locale: 'en',
    })
    expect(useAuthStore().isSignedIn).toBe(true)
    expect(router.currentRoute.value.path).toBe('/write')
  })

  it('a wrong code and a closed sign-up say so; staging shows its notice', async () => {
    vi.mocked(api.v1AuthOptions).mockResolvedValue(options(true, true))
    vi.mocked(api.v1AuthSignup).mockResolvedValue(reply(202, { data: { status: 'accepted' } }))
    vi.mocked(api.v1AuthSignupVerify).mockResolvedValueOnce(
      reply(422, { error: { code: 'invalid_code', message: '…' } }),
    )
    const { wrapper } = mountAt(SignupPage, '/signup', 'es')
    await flushPromises()
    expect(wrapper.get('[data-test="staging-marker"]').text()).toContain('Staging (pruebas)')
    await wrapper.get('[data-test="signup-email"]').setValue('r@x.test')
    await wrapper.get('[data-test="signup-email-step"]').trigger('submit')
    await flushPromises()
    await wrapper.get('[data-test="signup-code"]').setValue('000000')
    await wrapper.get('[data-test="signup-name"]').setValue('Rosa')
    await wrapper.get('[data-test="signup-pen-name"]').setValue('R. Vega')
    await wrapper.get('[data-test="signup-code-step"]').trigger('submit')
    await flushPromises()
    expect(wrapper.get('[data-test="signup-error"]').text()).toBe(
      'Ese código no ha funcionado. Revísalo o pide uno nuevo.',
    )
    expect(useAuthStore().isSignedIn).toBe(false)

    vi.mocked(api.v1AuthSignupVerify).mockResolvedValueOnce(reply(404))
    await wrapper.get('[data-test="signup-code-step"]').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-test="signup-closed"]').exists()).toBe(true)
  })
})

describe('Sign in links to sign-up', () => {
  it('only while sign-up is open', async () => {
    vi.mocked(api.v1AuthOptions).mockResolvedValue(options(false))
    const closed = mountAt(LoginPage, '/login').wrapper
    await flushPromises()
    expect(closed.find('[data-test="signup-link"]').exists()).toBe(false)

    vi.mocked(api.v1AuthOptions).mockResolvedValue(options(true))
    const open = mountAt(LoginPage, '/login', 'es').wrapper
    await flushPromises()
    const link = open.get('[data-test="signup-link"]')
    expect(link.text()).toBe('¿Eres guionista? Crea una cuenta')
    expect(link.attributes('href')).toBe('/signup')
  })
})
