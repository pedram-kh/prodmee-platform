import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import MembersPage from './MembersPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1CompanyShow: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1CompanyInvitationsIndex: vi.fn(),
  v1CompanyInvitationsStore: vi.fn(),
  v1CompanyInvitationsResend: vi.fn(),
  v1CompanyInvitationsRevoke: vi.fn(),
  v1CompanyMembersUpdate: vi.fn(),
  v1CompanyMembersDisable: vi.fn(),
  v1CompanyMembersEnable: vi.fn(),
}))

const COMPANY = '0192f0c8-0000-7000-8000-00000000000a'
const me = {
  id: 'u-me',
  email: 'me@example.test',
  name: 'Me',
  locale: 'en' as const,
  platformRole: 'none' as const,
}

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

function member(id: string, name: string, role: string, status = 'active') {
  return {
    id: `m-${id}`,
    user: { id, name, email: `${id}@example.test` },
    role,
    status,
    jobTitle: null,
  }
}

function setup(myRole: string, invitations: unknown[] = []) {
  vi.mocked(api.v1CompanyShow).mockResolvedValue(
    reply(200, {
      data: { id: COMPANY, name: 'Acme', defaultLocale: 'en', defaultCurrency: 'EUR', myRole },
    }),
  )
  vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
    reply(200, {
      data: [
        member('u-me', 'Me', myRole),
        member('u-own', 'Olga', 'owner'),
        member('u-mem', 'Mia', 'member'),
      ],
      meta: { nextCursor: null },
    }),
  )
  vi.mocked(api.v1CompanyInvitationsIndex).mockResolvedValue(
    reply(200, { data: invitations, meta: { nextCursor: null } }),
  )
}

async function mountMembers() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<p>home</p>' } },
      { path: '/members', name: 'members', component: MembersPage },
    ],
  })
  await router.push('/members')
  const wrapper = mount(MembersPage, { global: { plugins: [createAppI18n('en'), router] } })
  await flushPromises()
  return { wrapper, router }
}

describe('MembersPage', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    setToken('uuid|prodmee_t')
    setCompany(COMPANY)
    useAuthStore().user = me
    vi.clearAllMocks()
  })

  it('hides owner options from an admin, and offers no controls on owners or on themselves', async () => {
    setup('admin')
    const { wrapper } = await mountMembers()

    expect(wrapper.get('[data-test="title"]').text()).toBe('Members · Acme')
    const selects = wrapper.findAll('[data-test="role-select"]')
    expect(selects).toHaveLength(1) // only Mia: not Olga (owner), not Me
    expect(selects[0]?.findAll('option').map((o) => o.attributes('value'))).toEqual([
      'admin',
      'member',
      'external',
    ])
    expect(
      wrapper.get('[data-test="member-u-own@example.test"]').find('[data-test="disable"]').exists(),
    ).toBe(false)
    expect(
      wrapper
        .get('[data-test="invite-role"]')
        .findAll('option')
        .map((o) => o.attributes('value')),
    ).toEqual(['admin', 'member', 'external'])
  })

  it('offers the owner role to an owner', async () => {
    setup('owner')
    const { wrapper } = await mountMembers()

    expect(
      wrapper
        .get('[data-test="invite-role"]')
        .findAll('option')
        .map((o) => o.attributes('value')),
    ).toEqual(['owner', 'admin', 'member', 'external'])
    expect(wrapper.findAll('[data-test="role-select"]')).toHaveLength(2)
  })

  it('shows no invite form or invitations to a member', async () => {
    setup('member')
    const { wrapper } = await mountMembers()

    expect(wrapper.find('[data-test="invite-form"]').exists()).toBe(false)
    expect(api.v1CompanyInvitationsIndex).not.toHaveBeenCalled()
  })

  it('sends an invitation and shows the confirmation', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyInvitationsStore).mockResolvedValue(reply(201, { data: {} }))
    const { wrapper } = await mountMembers()

    await wrapper.get('[data-test="invite-email"]').setValue(' new@example.test ')
    await wrapper.get('[data-test="invite-name"]').setValue('Nia')
    await wrapper.get('[data-test="invite-role"]').setValue('external')
    await wrapper.get('[data-test="invite-form"]').trigger('submit')
    await flushPromises()

    expect(api.v1CompanyInvitationsStore).toHaveBeenCalledWith({
      email: 'new@example.test',
      name: 'Nia',
      role: 'external',
    })
    expect(wrapper.get('[data-test="message"]').text()).toBe('Invitation sent to new@example.test.')
  })

  it('shows the API reason when a change is refused', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersUpdate).mockResolvedValue(
      reply(409, { error: { code: 'last_owner', message: '…' } }),
    )
    const { wrapper } = await mountMembers()

    await wrapper.findAll('[data-test="role-select"]')[0]?.setValue('member')
    await flushPromises()

    expect(wrapper.get('[data-test="failure"]').text()).toBe(
      'A company needs at least one active owner.',
    )
  })

  it('flags an invitation whose inviter is no longer allowed (ruling C1)', async () => {
    setup('owner', [
      {
        id: 'i-1',
        email: 'late@example.test',
        role: 'member',
        invitedBy: { id: 'u-x', name: 'Ex Admin' },
        expiresAt: '2026-11-26T10:00:00Z',
        expired: false,
        lastSentAt: '2026-11-12T10:00:00Z',
        sendCount: 1,
        inviterAllowed: false,
      },
    ])
    const { wrapper } = await mountMembers()

    const row = wrapper.get('[data-test="invitation-late@example.test"]')
    expect(row.get('[data-test="inviter-not-allowed"]').text()).toContain(
      'Inviter no longer allowed',
    )
    expect(row.find('[data-test="resend"]').exists()).toBe(true)
    expect(row.find('[data-test="revoke"]').exists()).toBe(true)
  })
})
