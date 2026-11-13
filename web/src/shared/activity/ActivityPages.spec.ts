import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import NotificationPreferencesPage from '@/shared/notifications/NotificationPreferencesPage.vue'
import NotificationsPage from '@/shared/notifications/NotificationsPage.vue'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import CompanyActivityPage from './CompanyActivityPage.vue'
import SignInsPage from './SignInsPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1CompanyActivity: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1MeSignIns: vi.fn(),
  v1MeNotificationsIndex: vi.fn(),
  v1MeNotificationsRead: vi.fn(),
  v1MeNotificationsReadAll: vi.fn(),
  v1MeNotificationsUnread: vi.fn(),
  v1MeNotificationPreferencesShow: vi.fn(),
  v1MeNotificationPreferencesUpdate: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const at = new Date(Date.now() - 2 * 3_600_000).toISOString()

async function asRole(role: string): Promise<void> {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  setCompany(ACME)
  await useCompanyStore().load()
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(200, { data: { unread: 0 } }))
})

describe('CompanyActivityPage', () => {
  it('is offered to owners and admins only', async () => {
    await asRole('member')
    const wrapper = mountUi(CompanyActivityPage)
    await flushPromises()
    expect(wrapper.find('[data-test="activity-forbidden"]').exists()).toBe(true)
    expect(api.v1CompanyActivity).not.toHaveBeenCalled()
  })

  it('loads once the companies arrive after the page mounted (a direct page load)', async () => {
    vi.mocked(api.v1MeCompanies).mockResolvedValue(
      reply(200, { data: [{ id: ACME, name: 'Acme', role: 'owner', logo: null }] }),
    )
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, { data: [], meta: { nextCursor: null } }),
    )
    vi.mocked(api.v1CompanyActivity).mockResolvedValue(
      reply(200, { data: [], meta: { nextCursor: null } }),
    )
    setCompany(ACME)
    const wrapper = mountUi(CompanyActivityPage)
    await flushPromises()
    expect(api.v1CompanyActivity).not.toHaveBeenCalled()
    await useCompanyStore().load()
    await flushPromises()
    expect(api.v1CompanyActivity).toHaveBeenCalledTimes(1)
    expect(api.v1CompanyMembersIndex).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-test="activity-forbidden"]').exists()).toBe(false)
  })

  it('shows sentences, filters by event and person, and loads more', async () => {
    await asRole('admin')
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'm1',
            user: { id: 'u1', name: 'Olga Owner', email: 'o@x' },
            role: 'owner',
            status: 'active',
          },
        ],
        meta: { nextCursor: null },
      }),
    )
    vi.mocked(api.v1CompanyActivity).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'a1',
            event: 'member.role_changed',
            createdAt: at,
            actor: { id: 'u1', name: 'Olga Owner' },
            subject: { type: 'membership', id: 'm2', label: 'Mia Member' },
            properties: { from: 'member', to: 'admin' },
          },
          {
            id: 'a2',
            event: 'company.settings_changed',
            createdAt: at,
            actor: { id: 'u1', name: 'Olga Owner' },
            subject: { type: 'company', id: ACME, label: 'Acme' },
            properties: { fields: ['name', 'default_currency'] },
          },
        ],
        meta: { nextCursor: 'next' },
      }),
    )
    const wrapper = mountUi(CompanyActivityPage)
    await flushPromises()

    const text = wrapper.get('[data-test="activity-list"]').text()
    expect(text).toContain("Olga Owner changed Mia Member's role from Member to Admin")
    expect(text).toContain("Olga Owner changed the company's name, default currency")
    expect(text).toContain('2 hr. ago')
    await expectNoA11yViolations(document.body)

    await wrapper.get('[data-test="activity-event"]').setValue('member.disabled')
    await flushPromises()
    expect(api.v1CompanyActivity).toHaveBeenLastCalledWith({ limit: 50, event: 'member.disabled' })
    await wrapper.get('[data-test="activity-person"]').setValue('u1')
    await flushPromises()
    expect(api.v1CompanyActivity).toHaveBeenLastCalledWith({
      limit: 50,
      event: 'member.disabled',
      actor: 'u1',
    })

    await wrapper.get('[data-test="activity-more"]').trigger('click')
    await flushPromises()
    expect(api.v1CompanyActivity).toHaveBeenLastCalledWith({
      limit: 50,
      event: 'member.disabled',
      actor: 'u1',
      cursor: 'next',
    })
  })
})

describe('SignInsPage, NotificationsPage, NotificationPreferencesPage', () => {
  it('lists my sign-ins with failure reasons', async () => {
    vi.mocked(api.v1MeSignIns).mockResolvedValue(
      reply(200, {
        data: [
          { id: 's1', event: 'auth.signed_in', createdAt: at, reason: null },
          { id: 's2', event: 'auth.sign_in_failed', createdAt: at, reason: 'wrong_code' },
          { id: 's3', event: 'auth.locked', createdAt: at, reason: null },
        ],
        meta: { nextCursor: null },
      }),
    )
    const wrapper = mountUi(SignInsPage, {}, 'es')
    await flushPromises()
    const text = wrapper.get('[data-test="sign-ins"]').text()
    expect(text).toContain('Inicio de sesión')
    expect(text).toContain('Código incorrecto')
    expect(text).toContain('Bloqueado por demasiados códigos incorrectos')
    await expectNoA11yViolations(document.body)
  })

  it('lists notifications and marks one read', async () => {
    vi.mocked(api.v1MeNotificationsIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'n1',
            type: 'membership_disabled',
            read: false,
            createdAt: at,
            actor: null,
            company: { id: ACME, name: 'Acme' },
            data: {},
          },
        ],
        meta: { nextCursor: null },
      }),
    )
    vi.mocked(api.v1MeNotificationsRead).mockResolvedValue(reply(204))
    const wrapper = mountUi(NotificationsPage)
    await flushPromises()
    expect(wrapper.text()).toContain('Your access to Acme was disabled')
    await wrapper.get('[data-test="notification-membership_disabled"]').trigger('click')
    await flushPromises()
    expect(api.v1MeNotificationsRead).toHaveBeenCalledWith('n1')
    await expectNoA11yViolations(document.body)
  })

  it('saves preferences', async () => {
    vi.mocked(api.v1MeNotificationPreferencesShow).mockResolvedValue(
      reply(200, {
        data: [
          { type: 'invitation_accepted', inApp: true, email: false },
          { type: 'role_changed', inApp: true, email: true },
        ],
      }),
    )
    vi.mocked(api.v1MeNotificationPreferencesUpdate).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = mountUi(NotificationPreferencesPage)
    await flushPromises()
    await wrapper
      .get('[data-test="preference-role_changed"] [data-test="pref-email"]')
      .setValue(false)
    await wrapper.get('[data-test="preferences-save"]').trigger('click')
    await flushPromises()
    expect(api.v1MeNotificationPreferencesUpdate).toHaveBeenCalledWith({
      preferences: [
        { type: 'invitation_accepted', inApp: true, email: false },
        { type: 'role_changed', inApp: true, email: false },
      ],
    })
    await expectNoA11yViolations(document.body)
  })
})
