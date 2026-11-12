// Accessibility of the pages outside the shell (P1-03, test 22). Home and Team run axe in their
// own specs; the shell in AppShell.spec.ts.
import { beforeEach, describe, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import LoginPage from './auth/LoginPage.vue'
import HealthPage from './health/HealthPage.vue'
import AcceptInvitationPage from './invitations/AcceptInvitationPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1Health: vi.fn(),
  v1InvitationsLookup: vi.fn(),
  v1InvitationsAccept: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  setActivePinia(createPinia())
})

describe('pages pass an axe check', () => {
  it('login', async () => {
    mountUi(LoginPage)
    await flushPromises()
    await expectNoA11yViolations(document.body)
  })

  it('status', async () => {
    vi.mocked(api.v1Health).mockResolvedValue(
      reply(503, {
        data: { status: 'failing', checks: { database: 'ok', redis: 'failing', storage: 'ok' } },
      }),
    )
    mountUi(HealthPage, {}, 'es')
    await flushPromises()
    await expectNoA11yViolations(document.body)
  })

  it('accept invitation, offer and error states', async () => {
    sessionStorage.setItem('prodmee.invitation', 'a'.repeat(43))
    vi.mocked(api.v1InvitationsLookup).mockResolvedValue(
      reply(200, {
        data: {
          company: { id: 'c', name: 'Acme' },
          role: 'member',
          invitedBy: { name: 'Olga' },
          expiresAt: '2026-11-26T10:00:00Z',
        },
      }),
    )
    mountUi(AcceptInvitationPage)
    await flushPromises()
    await expectNoA11yViolations(document.body)

    document.body.innerHTML = ''
    vi.mocked(api.v1InvitationsLookup).mockResolvedValue(
      reply(403, { error: { code: 'invitation_email_mismatch', message: '…' } }),
    )
    mountUi(AcceptInvitationPage)
    await flushPromises()
    await expectNoA11yViolations(document.body)
  })
})
