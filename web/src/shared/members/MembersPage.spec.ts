import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import MembersPage from './MembersPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1CompanyShow: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1CompanyInvitationsIndex: vi.fn(),
  v1CompanyInvitationsStore: vi.fn(),
  v1CompanyInvitationsResend: vi.fn(),
  v1CompanyInvitationsRevoke: vi.fn(),
  v1CompanyMembersUpdate: vi.fn(),
  v1CompanyMembersDisable: vi.fn(),
  v1CompanyMembersEnable: vi.fn(),
  v1GreenlightCommitteeIndex: vi.fn(),
  // CH-008: the Team page also reads the company's groups.
  v1CompanyGroupsIndex: vi.fn(),
  v1GreenlightCommitteeStore: vi.fn(),
  v1GreenlightCommitteeDestroy: vi.fn(),
}))

const COMPANY = '0192f0c8-0000-7000-8000-00000000000a'
const me = {
  id: 'u-me',
  email: 'me@example.test',
  name: 'Me',
  accountName: 'Me',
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

function member(
  id: string,
  name: string,
  role: string,
  status = 'active',
  accountDisabled = false,
) {
  return {
    id: `m-${id}`,
    user: { id, name, email: `${id}@example.test` },
    role,
    status,
    accountDisabled,
    jobTitle: null,
  }
}

function setup(myRole: string, invitations: unknown[] = []) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: COMPANY, name: 'Acme', role: myRole }] }),
  )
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
  // P3: no committee yet, and nobody to seat (the committee tests set their own).
  vi.mocked(api.v1CompanyGroupsIndex).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(
    reply(200, { data: { members: [], candidates: [], can: { manage: false } } }),
  )
}

async function mountMembers() {
  const wrapper = mountUi({ render: () => h('div', [h(MembersPage), h(PmConfirm)]) })
  await flushPromises()
  return wrapper
}

function row(email: string): HTMLElement {
  return document.querySelector(`[data-test="member-${email}"]`) as HTMLElement
}

async function chooseRole(email: string, role: string): Promise<void> {
  const select = row(email).querySelector('[data-test="role-select"]') as HTMLSelectElement
  select.value = role
  select.dispatchEvent(new Event('change'))
  await flushPromises()
}

function confirmDialog(): HTMLElement | null {
  return document.querySelector('[role="dialog"]')
}

async function answer(ok: boolean): Promise<void> {
  ;(
    document.querySelector(`[data-test="${ok ? 'confirm-ok' : 'confirm-cancel'}"]`) as HTMLElement
  ).click()
  await flushPromises()
}

describe('MembersPage', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    setToken('uuid|prodmee_t')
    setCompany(COMPANY)
    useAuthStore().user = me
    vi.clearAllMocks()
    toastState.toasts = []
  })

  it('hides owner options from an admin, and offers no controls on owners or on themselves', async () => {
    setup('admin')
    const wrapper = await mountMembers()

    // P8 (F1): the header says "Team"; "Members" stays as the table caption.
    expect(wrapper.get('h1').text()).toBe('Team')
    expect(wrapper.get('caption').text()).toBe('Members')
    // F3: your own row has no actions, so its actions cell is empty (no stacked label).
    expect(
      row('u-me@example.test').querySelector('td:last-child')?.getAttribute('data-empty'),
    ).toBe('true')
    const selects = wrapper.findAll('[data-test="role-select"]')
    expect(selects).toHaveLength(1) // only Mia: not Olga (owner), not Me
    expect(selects[0]?.findAll('option').map((o) => o.attributes('value'))).toEqual([
      'admin',
      'member',
      'external',
    ])
    expect(row('u-own@example.test').querySelector('[data-test="disable"]')).toBeNull()

    await wrapper.get('[data-test="invite-open"]').trigger('click')
    await flushPromises()
    const inviteRoles = [...document.querySelectorAll('[data-test="invite-role"] option')].map(
      (o) => o.getAttribute('value'),
    )
    expect(inviteRoles).toEqual(['admin', 'member', 'external'])
    await expectNoA11yViolations(document.body)
  })

  it('each name opens a mini profile card with the photo and a link to the profile (P1-04)', async () => {
    setup('member')
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            // CH-007 F5: the server sends the shown name (the display name) as user.name.
            ...member('u-own', 'Olga Ruiz', 'owner'),
            profile: {
              displayName: 'Olga Ruiz',
              headline: 'Producer, Madrid',
              primaryRole: 'Producer',
              locations: [{ country: 'ES', city: 'Madrid' }],
              languages: ['es', 'en'],
              creditCount: 3,
              availability: 'From August',
              photo: { sm: 'http://files.test/sm.webp', lg: 'http://files.test/lg.webp' },
            },
          },
        ],
        meta: { nextCursor: null },
      }),
    )
    const wrapper = await mountMembers()
    const open = wrapper.get('[data-test="member-card-open"]')
    expect(open.get('[data-test="avatar-photo"]').attributes('src')).toBe(
      'http://files.test/sm.webp',
    )

    await open.trigger('click')
    await flushPromises()
    const card = document.querySelector('[data-test="member-card"]')
    expect(card?.textContent).toContain('Olga Ruiz')
    expect(card?.textContent).toContain('Producer, Madrid')
    expect(card?.textContent).toContain('Madrid · Spanish, English · 3 credits')
    expect(card?.textContent).toContain('From August')
    expect(card?.querySelector('[data-test="member-card-view"]')?.getAttribute('href')).toBe(
      '/team/m-u-own',
    )
    await expectNoA11yViolations(document.body)
  })

  it('offers the owner role to an owner', async () => {
    setup('owner')
    const wrapper = await mountMembers()

    expect(wrapper.findAll('[data-test="role-select"]')).toHaveLength(2)
    await wrapper.get('[data-test="invite-open"]').trigger('click')
    await flushPromises()
    const inviteRoles = [...document.querySelectorAll('[data-test="invite-role"] option')].map(
      (o) => o.getAttribute('value'),
    )
    expect(inviteRoles).toEqual(['owner', 'admin', 'member', 'external'])
  })

  it('marks a member whose account Prodmee disabled, next to an unchanged membership status (P2-01 walk F8)', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, {
        data: [member('u-me', 'Me', 'owner'), member('u-lock', 'Locked', 'member', 'active', true)],
        meta: { nextCursor: null },
      }),
    )
    const wrapper = await mountMembers()
    const row = wrapper.get('[data-test="member-u-lock@example.test"]')
    expect(row.get('[data-test="member-account-disabled"]').text()).toBe('Account disabled')
    expect(row.text()).toContain('Active')
    expect(wrapper.findAll('[data-test="member-account-disabled"]')).toHaveLength(1)
    await expectNoA11yViolations(document.body)
  })

  it('shows no invite button or invitations to a member', async () => {
    setup('member')
    const wrapper = await mountMembers()

    expect(wrapper.find('[data-test="invite-open"]').exists()).toBe(false)
    expect(api.v1CompanyInvitationsIndex).not.toHaveBeenCalled()
    await expectNoA11yViolations(document.body)
  })

  it('the team page invites from a dialog and shows a toast', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyInvitationsStore).mockResolvedValue(reply(201, { data: {} }))
    const wrapper = await mountMembers()

    await wrapper.get('[data-test="invite-open"]').trigger('click')
    await flushPromises()
    const email = document.querySelector('[data-test="invite-email"]') as HTMLInputElement
    const name = document.querySelector('[data-test="invite-name"]') as HTMLInputElement
    const role = document.querySelector('[data-test="invite-role"]') as HTMLSelectElement
    email.value = ' new@example.test '
    email.dispatchEvent(new Event('input'))
    name.value = 'Nia'
    name.dispatchEvent(new Event('input'))
    role.value = 'external'
    role.dispatchEvent(new Event('change'))
    ;(document.querySelector('[data-test="invite-form"]') as HTMLFormElement).requestSubmit()
    await flushPromises()

    expect(api.v1CompanyInvitationsStore).toHaveBeenCalledWith({
      email: 'new@example.test',
      name: 'Nia',
      role: 'external',
    })
    expect(toastState.toasts.map((t) => t.message)).toEqual([
      'Invitation sent to new@example.test.',
    ])
    expect(confirmDialog()).toBeNull()
  })

  it('shows the API reason when a change is refused', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersUpdate).mockResolvedValue(
      reply(409, { error: { code: 'last_owner', message: '…' } }),
    )
    const wrapper = await mountMembers()

    await chooseRole('u-mem@example.test', 'admin')

    expect(api.v1CompanyMembersUpdate).toHaveBeenCalledWith('m-u-mem', { role: 'admin' })
    expect(wrapper.get('[data-test="failure"]').text()).toBe(
      'A company needs at least one active owner.',
    )
  })

  it('C2: other role changes are direct, with no confirmation', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersUpdate).mockResolvedValue(reply(200, { data: {} }))
    await mountMembers()

    await chooseRole('u-mem@example.test', 'external')

    expect(confirmDialog()).toBeNull()
    expect(api.v1CompanyMembersUpdate).toHaveBeenCalledWith('m-u-mem', { role: 'external' })
  })

  it('C2: making someone an owner asks first; cancel changes nothing, confirm applies it', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersUpdate).mockResolvedValue(reply(200, { data: {} }))
    await mountMembers()

    await chooseRole('u-mem@example.test', 'owner')
    expect(confirmDialog()?.textContent).toContain('Make Mia an owner?')
    await answer(false)
    expect(api.v1CompanyMembersUpdate).not.toHaveBeenCalled()

    await chooseRole('u-mem@example.test', 'owner')
    await answer(true)
    expect(api.v1CompanyMembersUpdate).toHaveBeenCalledWith('m-u-mem', { role: 'owner' })
  })

  it('C2: changing an owner to another role asks first', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersUpdate).mockResolvedValue(reply(200, { data: {} }))
    await mountMembers()

    await chooseRole('u-own@example.test', 'admin')
    expect(confirmDialog()?.textContent).toContain('Remove Olga as owner?')
    expect(confirmDialog()?.textContent).toContain('Olga will become Admin')
    await answer(true)
    expect(api.v1CompanyMembersUpdate).toHaveBeenCalledWith('m-u-own', { role: 'admin' })
  })

  it('confirms disabling in a dialog', async () => {
    setup('owner')
    vi.mocked(api.v1CompanyMembersDisable).mockResolvedValue(reply(200, { data: {} }))
    await mountMembers()

    ;(row('u-mem@example.test').querySelector('[data-test="disable"]') as HTMLElement).click()
    await flushPromises()
    expect(confirmDialog()?.textContent).toContain('Disable Mia?')
    await answer(true)
    expect(api.v1CompanyMembersDisable).toHaveBeenCalledWith('m-u-mem')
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
    await mountMembers()

    const invitation = document.querySelector(
      '[data-test="invitation-late@example.test"]',
    ) as HTMLElement
    expect(invitation.querySelector('[data-test="inviter-not-allowed"]')?.textContent).toContain(
      'Inviter no longer allowed',
    )
    expect(invitation.querySelector('[data-test="resend"]')).not.toBeNull()
    expect(invitation.querySelector('[data-test="revoke"]')).not.toBeNull()
    await expectNoA11yViolations(document.body)
  })

  // P3 (A2, prototype L1716–L1724): the committee chip, and owners and admins seat or unseat.
  it('shows the greenlight committee chip and lets an owner seat and unseat a member', async () => {
    setup('owner')
    const seats = (members: string[], candidates: string[]) =>
      reply<never>(200, {
        data: {
          members: members.map((id) => ({ id, name: id, counts: true })),
          candidates: candidates.map((id) => ({ id, name: id, counts: true })),
          can: { manage: true },
        },
      })
    vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(seats(['u-own'], ['u-me', 'u-mem']))
    const wrapper = await mountMembers()
    expect(
      row('u-own@example.test').querySelector('[data-test="member-committee"]')?.textContent,
    ).toContain('Greenlight committee')
    expect(row('u-mem@example.test').querySelector('[data-test="member-committee"]')).toBeNull()
    // CH-007 F8: your own row has the committee button ("Add me"); F3's other controls stay off it.
    expect(
      row('u-me@example.test').querySelector('[data-test="committee-add"]')?.textContent?.trim(),
    ).toBe('Add me to the committee')
    expect(row('u-me@example.test').querySelector('[data-test="disable"]')).toBeNull()
    // Nothing on the row moved: the name, role and status cells are where they were.
    expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual([
      'Name',
      'Email',
      'Role',
      'Status',
      'Actions',
    ])

    vi.mocked(api.v1GreenlightCommitteeStore).mockResolvedValue(reply(204, undefined))
    vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(seats(['u-own', 'u-mem'], ['u-me']))
    const add = row('u-mem@example.test').querySelector(
      '[data-test="committee-add"]',
    ) as HTMLElement
    expect(add.getAttribute('aria-label')).toBe('Add to committee: Mia')
    add.click()
    await flushPromises()
    expect(api.v1GreenlightCommitteeStore).toHaveBeenCalledWith({ userId: 'u-mem' })
    expect(row('u-mem@example.test').querySelector('[data-test="member-committee"]')).not.toBeNull()
    expect(toastState.toasts.map((x) => x.message)).toContain('Mia is on the greenlight committee.')

    vi.mocked(api.v1GreenlightCommitteeDestroy).mockResolvedValue(reply(204, undefined))
    ;(
      row('u-own@example.test').querySelector('[data-test="committee-remove"]') as HTMLElement
    ).click()
    await flushPromises()
    expect(api.v1GreenlightCommitteeDestroy).toHaveBeenCalledWith('u-own')
    await expectNoA11yViolations(wrapper.element as HTMLElement)
  })

  // CH-007 F8 (Pedram 2026-11-30): an owner adds and removes themself; C2's refusal is shown.
  it('lets an owner add themself to the committee and remove themself', async () => {
    setup('owner')
    const seats = (members: string[], candidates: string[]) =>
      reply<never>(200, {
        data: {
          members: members.map((id) => ({ id, name: id, counts: true })),
          candidates: candidates.map((id) => ({ id, name: id, counts: true })),
          can: { manage: true },
        },
      })
    vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(seats([], ['u-me', 'u-mem']))
    const wrapper = await mountMembers()
    vi.mocked(api.v1GreenlightCommitteeStore).mockResolvedValue(reply(204, undefined))
    vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(seats(['u-me'], ['u-mem']))
    const add = row('u-me@example.test').querySelector('[data-test="committee-add"]') as HTMLElement
    expect(add.getAttribute('aria-label')).toBe('Add me to the committee')
    add.click()
    await flushPromises()
    expect(api.v1GreenlightCommitteeStore).toHaveBeenCalledWith({ userId: 'u-me' })
    expect(toastState.toasts.map((x) => x.message)).toContain(
      'You are on the greenlight committee.',
    )

    vi.mocked(api.v1GreenlightCommitteeDestroy).mockResolvedValue(
      reply<never>(409, {
        error: { code: 'greenlight_pool_empty', message: 'The last member cannot leave.' },
      }),
    )
    const remove = row('u-me@example.test').querySelector(
      '[data-test="committee-remove"]',
    ) as HTMLElement
    expect(remove.textContent?.trim()).toBe('Remove me from the committee')
    remove.click()
    await flushPromises()
    expect(api.v1GreenlightCommitteeDestroy).toHaveBeenCalledWith('u-me')
    expect(toastState.toasts.map((x) => x.message)).not.toContain(
      'You are no longer on the greenlight committee.',
    )
    await expectNoA11yViolations(wrapper.element as HTMLElement)
  })

  it('a member sees the chip but no committee buttons', async () => {
    setup('member')
    vi.mocked(api.v1GreenlightCommitteeIndex).mockResolvedValue(
      reply(200, {
        data: {
          members: [{ id: 'u-mem', name: 'Mia', counts: true }],
          candidates: [],
          can: { manage: false },
        },
      }),
    )
    await mountMembers()
    expect(row('u-mem@example.test').querySelector('[data-test="member-committee"]')).not.toBeNull()
    expect(document.querySelector('[data-test="committee-add"]')).toBeNull()
    expect(document.querySelector('[data-test="committee-remove"]')).toBeNull()
  })
})
