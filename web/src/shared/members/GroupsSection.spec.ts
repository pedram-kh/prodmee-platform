import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { GroupResource, MemberResource } from '@/api/generated/prodmee'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import GroupsSection from './GroupsSection.vue'

/*
 * CH-008 (G1, G2, P1 = A): the Team page's groups for owners and admins: create, rename, remove
 * (asking first, naming what is lost), and put people in them. Only active owners, admins and
 * members are offered (never an external, never someone disabled).
 */

vi.mock('@/api/generated/prodmee', () => ({
  v1CompanyGroupsStore: vi.fn(),
  v1CompanyGroupsUpdate: vi.fn(),
  v1CompanyGroupsDestroy: vi.fn(),
  v1CompanyGroupsMembersStore: vi.fn(),
  v1CompanyGroupsMembersDestroy: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const member = (id: string, name: string, role: string, status = 'active') =>
  ({
    id,
    user: { id: `u-${id}`, name, email: `${id}@x.test` },
    role,
    status,
  }) as unknown as MemberResource
const MEMBERS = [
  member('m1', 'Ana', 'owner'),
  member('m2', 'Mia', 'member'),
  member('m3', 'Eva', 'external'),
  member('m4', 'Gus', 'member', 'disabled'),
]
const MEXICO: GroupResource = {
  id: 'g-mx',
  name: 'Mexico',
  projects: 3,
  people: [{ userId: 'u-m1', membershipId: 'm1', name: 'Ana', role: 'owner' }],
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  vi.clearAllMocks()
  toastState.toasts = []
  confirmState.pending = null
})

describe('GroupsSection', () => {
  it('lists each group with its counts and people; offers only active owners, admins and members not in it', async () => {
    const wrapper = mountUi(GroupsSection, { props: { groups: [MEXICO], members: MEMBERS } })
    await flushPromises()
    const group = wrapper.get('[data-test="group-Mexico"]')
    expect(group.text()).toContain('1 people · 3 projects')
    expect(group.findAll('[data-test="group-person"]').map((c) => c.text())).toEqual(['Ana'])
    const offered = group.findAll('[data-test="group-add-person"] option').map((o) => o.text())
    expect(offered).toEqual(['Add a person…', 'Mia'])
    await expectNoA11yViolations(wrapper.element)
  })

  it('creates a group from the dialog and passes the new list up', async () => {
    const next = [MEXICO, { id: 'g-es', name: 'Spain', projects: 0, people: [] }]
    vi.mocked(api.v1CompanyGroupsStore).mockResolvedValue(reply(200, { data: next }))
    const wrapper = mountUi(GroupsSection, { props: { groups: [MEXICO], members: MEMBERS } })
    await wrapper.get('[data-test="group-new"]').trigger('click')
    await flushPromises()
    const input = document.querySelector<HTMLInputElement>('[data-test="group-name"]')!
    input.value = 'Spain'
    input.dispatchEvent(new Event('input'))
    document
      .querySelector<HTMLFormElement>('[data-test="group-form"]')!
      .dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(api.v1CompanyGroupsStore).toHaveBeenCalledWith({ name: 'Spain' })
    expect(wrapper.emitted('changed')?.[0]).toEqual([next])
  })

  it('removes a group only after a confirm that names its projects and people (P1 = A)', async () => {
    vi.mocked(api.v1CompanyGroupsDestroy).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = mountUi(GroupsSection, { props: { groups: [MEXICO], members: MEMBERS } })
    await wrapper.get('[data-test="group-remove"]').trigger('click')
    await flushPromises()
    expect(confirmState.pending?.message).toContain('It is on 3 projects; its 1 people lose')
    expect(api.v1CompanyGroupsDestroy).not.toHaveBeenCalled()
    settleConfirm(true)
    await flushPromises()
    expect(api.v1CompanyGroupsDestroy).toHaveBeenCalledWith('g-mx')
  })
})
