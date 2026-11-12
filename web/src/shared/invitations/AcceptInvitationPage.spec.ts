import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { getCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import AcceptInvitationPage from './AcceptInvitationPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1InvitationsLookup: vi.fn(),
  v1InvitationsAccept: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

const TOKEN = 'a'.repeat(43)
const COMPANY = '0192f0c8-0000-7000-8000-00000000000a'

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

async function open(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<p>home</p>' } },
      { path: '/login', name: 'login', component: { template: '<p>login</p>' } },
      { path: '/invitations/accept', name: 'accept-invitation', component: AcceptInvitationPage },
    ],
  })
  await router.push(path)
  const wrapper = mount(AcceptInvitationPage, {
    global: { plugins: [createAppI18n('en'), router] },
  })
  await flushPromises()
  return { wrapper, router }
}

describe('AcceptInvitationPage', () => {
  beforeEach(() => {
    localStorage.clear()
    sessionStorage.clear()
    setActivePinia(createPinia())
    setToken('uuid|prodmee_t')
    vi.clearAllMocks()
  })

  it('moves the token out of the URL, shows the company and accepts', async () => {
    vi.mocked(api.v1InvitationsLookup).mockResolvedValue(
      reply(200, {
        data: {
          company: { id: COMPANY, name: 'Acme' },
          role: 'admin',
          invitedBy: { name: 'Olga' },
          expiresAt: '2026-11-26T10:00:00Z',
        },
      }),
    )
    vi.mocked(api.v1InvitationsAccept).mockResolvedValue(
      reply(200, { data: { company: { id: COMPANY, name: 'Acme' }, role: 'admin' } }),
    )
    const { wrapper, router } = await open(`/invitations/accept?token=${TOKEN}`)

    expect(router.currentRoute.value.fullPath).toBe('/invitations/accept')
    expect(sessionStorage.getItem('prodmee.invitation')).toBe(TOKEN)
    expect(api.v1InvitationsLookup).toHaveBeenCalledWith({ token: TOKEN })
    expect(wrapper.get('[data-test="offer"]').text()).toBe(
      'Olga invited you to join Acme as Admin.',
    )

    await wrapper.get('[data-test="accept"]').trigger('click')
    await flushPromises()

    expect(api.v1InvitationsAccept).toHaveBeenCalledWith({ token: TOKEN })
    expect(getCompany()).toBe(COMPANY)
    expect(sessionStorage.getItem('prodmee.invitation')).toBeNull()
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('shows the wrong-email message with a sign-out button', async () => {
    vi.mocked(api.v1InvitationsLookup).mockResolvedValue(
      reply(403, { error: { code: 'invitation_email_mismatch', message: '…' } }),
    )
    vi.mocked(api.v1AuthLogout).mockResolvedValue(reply(204, undefined))
    const { wrapper, router } = await open(`/invitations/accept?token=${TOKEN}`)

    expect(wrapper.get('[data-test="state-wrongEmail"]').text()).toContain(
      'sent to a different email',
    )
    await wrapper.get('[data-test="sign-out"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/invitations/accept')
    // The token stays in this tab's session storage for after sign-in.
    expect(sessionStorage.getItem('prodmee.invitation')).toBe(TOKEN)
  })

  it('shows the invalid message for an unknown or expired link', async () => {
    vi.mocked(api.v1InvitationsLookup).mockResolvedValue(
      reply(404, { error: { code: 'invitation_not_found', message: '…' } }),
    )
    const { wrapper } = await open(`/invitations/accept?token=${TOKEN}`)

    expect(wrapper.get('[data-test="state-invalid"]').text()).toContain('not valid or has expired')
    expect(wrapper.find('[data-test="accept"]').exists()).toBe(false)
  })

  it('without a token, says the link is invalid and calls nothing', async () => {
    const { wrapper } = await open('/invitations/accept')

    expect(wrapper.find('[data-test="state-invalid"]').exists()).toBe(true)
    expect(api.v1InvitationsLookup).not.toHaveBeenCalled()
  })
})
