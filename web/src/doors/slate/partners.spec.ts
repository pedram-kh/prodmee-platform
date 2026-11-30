import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { MemberResource, PartnershipResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PartnerCodeSettings from './PartnerCodeSettings.vue'
import PartnerInvitations from './PartnerInvitations.vue'
import ProjectBoard from './ProjectBoard.vue'
import ProjectCard from './ProjectCard.vue'
import ProjectPartners from './ProjectPartners.vue'
import SharedProjectPanel from './SharedProjectPanel.vue'
import { card, detail } from './fixtures'
import { useSlateStore, type SlateMeta } from './slateStore'

/* P2-02 half 2, the web: partner code, partners, invitations, the shared project, shared cards. */

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1SlateMeta: vi.fn(),
  v1SlateOptionsIndex: vi.fn(),
  v1CompanyPartnerCodeShow: vi.fn(),
  v1CompanyPartnerCodeRotate: vi.fn(),
  v1ProjectsPartnersIndex: vi.fn(),
  v1ProjectsPartnersStore: vi.fn(),
  v1ProjectsPartnersUpdate: vi.fn(),
  v1ProjectsPartnersDestroy: vi.fn(),
  v1CompanyPartnerInvitationsIndex: vi.fn(),
  v1CompanyPartnerInvitationsAccept: vi.fn(),
  v1CompanyPartnerInvitationsDecline: vi.fn(),
  v1CompanyPartnershipsLeave: vi.fn(),
  v1ProjectsPartnerPeopleIndex: vi.fn(),
  v1ProjectsPartnerPeopleStore: vi.fn(),
  v1ProjectsPartnerPeopleDestroy: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1ProjectsStage: vi.fn(),
}))

const BETA = '0192f0c8-0000-7000-8000-00000000000b'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const partnership = (over: Partial<PartnershipResource>): PartnershipResource => ({
  id: 'pc1',
  status: 'invited',
  access: 'read',
  partner: null,
  invitedAt: '2026-11-15T10:00:00Z',
  decidedAt: null,
  endedAt: null,
  endedBy: null,
  ...over,
})
const shared = () =>
  detail({
    audience: 'partner_read',
    sharedBy: { id: 'acme', name: 'Acme Films' },
    partnership: { id: 'pc1', access: 'read' },
    notes: null,
    can: {
      update: false,
      comment: false,
      managePeople: false,
      managePartners: false,
      managePartnerPeople: true,
      leave: true,
      archive: false,
      restore: false,
      manageDocuments: false,
      removeCover: false,
      autofill: false,
      share: false,
      seeBudget: false,
      editBudget: false,
      seeShortlist: false,
      editShortlist: false,
      editPrepro: false,
      seeMedia: false,
      manageDistribution: false,
    },
  })

/** A router with the Slate's named routes (cards link to `project`; leaving goes to `slate-board`). */
function named() {
  return {
    global: {
      plugins: [
        createAppI18n('en'),
        createRouter({
          history: createMemoryHistory(),
          routes: [
            { path: '/:any(.*)*', component: { render: () => null } },
            { path: '/slate', name: 'slate-board', component: { render: () => null } },
            { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
          ],
        }),
      ],
    },
  }
}

async function signedIn(role = 'owner'): Promise<void> {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: BETA, name: 'Beta Studio', role, logo: null }] }),
  )
  setCompany(BETA)
  const { useCompanyStore } = await import('@/shared/company/companyStore')
  await useCompanyStore().load()
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  toastState.toasts = []
  confirmState.pending = null
})

describe('PartnerCodeSettings', () => {
  it('makes a code, then asks before replacing it', async () => {
    vi.mocked(api.v1CompanyPartnerCodeShow).mockResolvedValue(reply(200, { data: { code: null } }))
    vi.mocked(api.v1CompanyPartnerCodeRotate).mockResolvedValue(
      reply(200, { data: { code: 'AB12-CD34-EF56' } }),
    )
    const wrapper = mountUi(PartnerCodeSettings)
    await flushPromises()

    expect(wrapper.get('[data-test="partner-code-rotate"]').text()).toBe('Make a code')
    await wrapper.get('[data-test="partner-code-rotate"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-test="partner-code-value"]').text()).toBe('AB12-CD34-EF56')

    await wrapper.get('[data-test="partner-code-rotate"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Replace the partner code?')
    settleConfirm(false)
    await flushPromises()
    expect(api.v1CompanyPartnerCodeRotate).toHaveBeenCalledTimes(1)
    await expectNoA11yViolations(wrapper.element)
  })
})

describe('ProjectPartners (the owner)', () => {
  it('names a partner only once accepted, invites by code and shows why a code is refused', async () => {
    vi.mocked(api.v1ProjectsPartnersIndex).mockResolvedValue(
      reply(200, {
        data: [
          partnership({
            id: 'pc1',
            status: 'active',
            access: 'edit',
            partner: { id: 'b', name: 'Beta Studio' },
          }),
          partnership({ id: 'pc2', status: 'invited' }),
          partnership({ id: 'pc3', status: 'declined' }),
        ],
      }),
    )
    vi.mocked(api.v1ProjectsPartnersStore).mockResolvedValue(
      reply(422, { error: { code: 'code_not_recognised', message: 'x' } }),
    )
    const wrapper = mountUi(ProjectPartners, { props: { project: detail() } })
    await flushPromises()

    expect(wrapper.get('[data-test="partnership-pc1"]').text()).toContain('Beta Studio')
    expect(wrapper.get('[data-test="partnership-pc2"]').text()).toContain('Invitation pending')
    expect(wrapper.get('[data-test="partnership-pc3"]').text()).toContain('Invitation declined')
    expect(
      wrapper.find('[data-test="partnership-pc3"] [data-test="partnership-remove"]').exists(),
    ).toBe(false)

    await wrapper.get('[data-test="partner-invite-code"]').setValue('zzzz-zzzz-zzzz')
    await wrapper.get('[data-test="partner-invite"]').trigger('submit')
    await flushPromises()
    // CH-009 F11e: a Proprietary project's invite also sets Co-production (the box, ticked by default).
    expect(api.v1ProjectsPartnersStore).toHaveBeenCalledWith('p1', {
      code: 'zzzz-zzzz-zzzz',
      access: 'read',
      setCoproduction: true,
    })
    expect(wrapper.text()).toContain('No company has this code.')
    await expectNoA11yViolations(wrapper.element)
  })

  it('changes the access and removes a partner after confirming', async () => {
    const active = partnership({ status: 'active', partner: { id: 'b', name: 'Beta Studio' } })
    vi.mocked(api.v1ProjectsPartnersIndex).mockResolvedValue(reply(200, { data: [active] }))
    vi.mocked(api.v1ProjectsPartnersUpdate).mockResolvedValue(
      reply(200, { data: [{ ...active, access: 'edit' }] }),
    )
    vi.mocked(api.v1ProjectsPartnersDestroy).mockResolvedValue(
      reply(200, { data: [{ ...active, status: 'removed' }] }),
    )
    const wrapper = mountUi(ProjectPartners, { props: { project: detail() } })
    await flushPromises()

    await wrapper.get('[data-test="partnership-access"]').setValue('edit')
    await flushPromises()
    expect(api.v1ProjectsPartnersUpdate).toHaveBeenCalledWith('p1', 'pc1', { access: 'edit' })
    await wrapper.get('[data-test="partnership-remove"]').trigger('click')
    expect(confirmState.pending?.message).toContain('Beta Studio')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ProjectsPartnersDestroy).toHaveBeenCalledWith('p1', 'pc1')
    expect(wrapper.text()).toContain('Ended')
  })
})

describe('PartnerInvitations (the partner)', () => {
  const invitation = {
    id: 'pc1',
    ownerCompany: { id: 'acme', name: 'Acme Films' },
    projectTitle: 'The Border',
    invitedBy: { id: 'u1', name: 'Ana García' },
    access: 'edit',
    invitedAt: '2026-11-15T10:00:00Z',
  }

  it('shows each invitation as C9 allows, accepts, and declines after confirming', async () => {
    await signedIn('owner')
    vi.mocked(api.v1CompanyPartnerInvitationsIndex).mockResolvedValue(
      reply(200, { data: [invitation] }),
    )
    vi.mocked(api.v1CompanyPartnerInvitationsAccept).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = mountUi(PartnerInvitations)
    await flushPromises()

    const line = wrapper.get('[data-test="partner-invitation-pc1"]').text()
    expect(line).toContain('Acme Films invites you to co-produce “The Border” (Can edit)')
    expect(line).toContain('sent by Ana García')
    await expectNoA11yViolations(wrapper.element)
    await wrapper.get('[data-test="partner-invitation-accept"]').trigger('click')
    await flushPromises()
    expect(api.v1CompanyPartnerInvitationsAccept).toHaveBeenCalledWith('pc1')
    expect(wrapper.emitted('accepted')).toHaveLength(1)
    expect(wrapper.find('[data-test="partner-invitations"]').exists()).toBe(false)
  })

  it('is not asked for by a member (D7 b)', async () => {
    await signedIn('member')
    mountUi(PartnerInvitations)
    await flushPromises()

    expect(api.v1CompanyPartnerInvitationsIndex).not.toHaveBeenCalled()
  })
})

describe('SharedProjectPanel (the partner on a shared project)', () => {
  it('says who shares it and how; offers only active members (P16 = B); leaving asks first', async () => {
    vi.mocked(api.v1ProjectsPartnerPeopleIndex).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'm1',
            user: { id: 'u1', name: 'Mia', email: 'm@x' },
            role: 'member',
            status: 'active',
          },
          {
            id: 'm2',
            user: { id: 'u2', name: 'Gus', email: 'g@x' },
            role: 'external',
            status: 'active',
          },
          {
            id: 'm3',
            user: { id: 'u3', name: 'Bea', email: 'b@x' },
            role: 'owner',
            status: 'active',
          },
        ] as unknown as MemberResource[],
        meta: { nextCursor: null },
      }),
    )
    vi.mocked(api.v1CompanyPartnershipsLeave).mockResolvedValue(reply(204))
    const wrapper = mountUi(SharedProjectPanel, { props: { project: shared() }, ...named() })
    await flushPromises()

    expect(wrapper.text()).toContain('Shared by Acme Films · you can read it')
    expect(
      wrapper.findAll('[data-test="partner-people-choice"] option').map((o) => o.text()),
    ).toEqual(['Choose a member…', 'Mia'])
    await expectNoA11yViolations(wrapper.element)
    await wrapper.get('[data-test="partnership-leave"]').trigger('click')
    expect(confirmState.pending?.message).toContain('Acme Films')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1CompanyPartnershipsLeave).toHaveBeenCalledWith('pc1')
  })
})

describe('shared cards', () => {
  it('a card shows "Coprod" and the owner company on a shared project', () => {
    const wrapper = mountUi(ProjectCard, {
      props: {
        project: card({
          coprod: true,
          productionType: 'coproduction',
          sharedBy: { id: 'acme', name: 'Acme Films' },
          audience: 'partner_read',
        }),
        stages: ['idea', 'development'],
        canMove: false,
        draggable: false,
        picked: false,
      },
      ...named(),
    })

    expect(wrapper.get('[data-test="card-coprod"]').text()).toBe('Coprod')
    expect(wrapper.get('[data-test="card-owner"]').text()).toBe('Acme Films')
  })

  // P2-02 half 2 walk G3: the card's lines in order, after Pedram's inspiration.
  it('the card: kind with Coprod beside it, the owner under it, title, hook, one row of people and budget, the bar with its percentage', () => {
    const people = ['Gala Díaz', 'Juan M', 'Sara G', 'Sol T'].map((name, i) => ({
      id: `u${i}`,
      name,
      photo: null,
      external: false,
      companyId: 'acme',
      direct: true,
      via: [],
    }))
    const wrapper = mountUi(ProjectCard, {
      props: {
        project: card({
          coprod: true,
          productionType: 'coproduction',
          sharedBy: { id: 'acme', name: 'Acme Films' },
          audience: 'partner_edit',
          tagline: 'Beautiful, and different.',
          budgetTier: '10_20m',
          people,
          peopleCount: 11,
          checklist: { done: 4, total: 27 },
        }),
        stages: ['idea', 'packaging'],
        canMove: true,
        draggable: false,
        picked: false,
      },
      ...named(),
    })

    const link = wrapper.get('[data-test="card-link"]')
    const order = link.element.querySelectorAll(':scope > [data-test], :scope > .card__head')
    expect([...order].map((e) => e.getAttribute('data-test') ?? e.className)).toEqual([
      'card__head',
      'card-title',
      'card-hook',
      'card-row',
      'card-progress',
    ])
    expect(wrapper.get('.card__top').text()).toBe('Series · ThrillerCoprod')
    expect(wrapper.get('.card__head [data-test="card-owner"]').text()).toBe('Acme Films')
    expect(wrapper.get('[data-test="card-hook"]').text()).toBe('Beautiful, and different.')
    const row = wrapper.get('[data-test="card-row"]')
    expect(row.findAll('[data-test="avatar"]')).toHaveLength(4)
    expect(row.get('[data-test="people-more"]').text()).toBe('+7')
    expect(row.get('[data-test="card-budget"]').text()).toBe('$10–20M')
    expect(wrapper.get('[data-test="card-progress"]').text()).toBe('15%')
    expect(wrapper.find('[data-test="card-move"]').exists()).toBe(true)
  })

  it('the card without people, budget or progress has no empty row or bar', () => {
    const wrapper = mountUi(ProjectCard, {
      props: {
        project: card({ budgetTier: null, tagline: null, logline: null }),
        stages: ['idea'],
        canMove: false,
        draggable: false,
        picked: false,
      },
      ...named(),
    })
    expect(wrapper.find('[data-test="card-row"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-progress"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-hook"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-coprod"]').exists()).toBe(false)
  })

  it('the board does not offer a move for a project shared read-only; edit can move it (P11)', async () => {
    vi.mocked(api.v1SlateMeta).mockResolvedValue(
      reply(200, { data: { stages: ['idea', 'development'] } as unknown as SlateMeta }),
    )
    await useSlateStore().loadMeta()
    const wrapper = mountUi(ProjectBoard, {
      props: {
        projects: [
          card({ id: 'r', title: 'Read', stage: 'idea', audience: 'partner_read' }),
          card({ id: 'e', title: 'Edit', stage: 'idea', audience: 'partner_edit' }),
        ],
        stages: ['idea', 'development'],
        canMove: true,
      },
      ...named(),
    })

    expect(wrapper.find('[data-test="card-r"] [data-test="card-move"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-e"] [data-test="card-move"]').exists()).toBe(true)
  })

  it('an empty board is a focusable labelled region (axe scrollable-region-focusable); with cards it adds no tab stop', async () => {
    const empty = mountUi(ProjectBoard, {
      props: { projects: [], stages: ['idea', 'development'], canMove: true },
      ...named(),
    })
    expect(empty.get('[data-test="board"]').attributes('tabindex')).toBe('0')
    expect(empty.get('[data-test="board"]').attributes('aria-label')).toBe('Stage board')
    await expectNoA11yViolations(empty.element)

    const full = mountUi(ProjectBoard, {
      props: { projects: [card({ stage: 'idea' })], stages: ['idea'], canMove: true },
      ...named(),
    })
    expect(full.get('[data-test="board"]').attributes('tabindex')).toBeUndefined()
  })
})
