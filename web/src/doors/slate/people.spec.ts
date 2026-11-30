import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { MemberResource, ProjectPersonResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PeopleStack from './PeopleStack.vue'
import ProjectFilterBar from './ProjectFilterBar.vue'
import ProjectPeople from './ProjectPeople.vue'
import { detail } from './fixtures'
import type { ProjectFilters } from './useProjectFilters'
import { filterParams } from './useProjectFilters'

/* P2-02 half 1, the web: the people on a project, the card's avatars and the people filter. */

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1SlateMeta: vi.fn(),
  v1SlateOptionsIndex: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1ProjectsPeopleIndex: vi.fn(),
  v1ProjectsPeopleStore: vi.fn(),
  v1ProjectsPeopleDestroy: vi.fn(),
  v1ProjectsPeople: vi.fn(),
  // CH-008: the People tab and the filter bar also read groups.
  v1ProjectsGroupsIndex: vi.fn(),
  v1CompanyGroupsIndex: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

const person = (
  id: string,
  name: string,
  external = false,
  companyId = ACME,
): ProjectPersonResource => ({
  id,
  name,
  photo: null,
  external,
  companyId,
  direct: true,
  via: [],
})
const ONE_COMPANY = { companies: [{ id: ACME, name: 'Acme' }] }
const listed = (...people: ProjectPersonResource[]) =>
  reply(200, { data: people, meta: ONE_COMPANY })
const member = (
  id: string,
  userId: string,
  name: string,
  role: MemberResource['role'] = 'member',
  status: MemberResource['status'] = 'active',
): MemberResource =>
  ({
    id,
    user: { id: userId, name, email: `${userId}@example.test` },
    role,
    status,
    accountDisabled: false,
    jobTitle: null,
    profile: null,
  }) as unknown as MemberResource

const filters = (patch: Partial<ProjectFilters> = {}): ProjectFilters => ({
  q: '',
  format: '',
  genre: '',
  origin: '',
  budget: '',
  stage: '',
  archived: false,
  prodType: '',
  people: [],
  group: '',
  ...patch,
})

async function signedIn(role = 'owner'): Promise<void> {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  setCompany(ACME)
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
  vi.mocked(api.v1ProjectsGroupsIndex).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1CompanyGroupsIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe('ProjectPeople', () => {
  it('lists the people, marks externals, and offers no changes without managePeople', async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(
      listed(person('u1', 'Ana García'), person('u2', 'Gus Guest', true)),
    )
    const project = detail({
      can: {
        update: true,
        comment: true,
        managePeople: false,
        managePartners: false,
        managePartnerPeople: false,
        leave: false,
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
    const wrapper = mountUi(ProjectPeople, { props: { project } })
    await flushPromises()

    // CH-001 Pedram's look F2: the title, its count as a caption beside it.
    expect(wrapper.get('.people__title').text()).toContain('People')
    expect(wrapper.get('[data-test="people-count"]').text()).toBe('2')
    expect(wrapper.get('[data-test="person-u2"]').text()).toContain('External')
    expect(wrapper.find('[data-test="person-u1"] [data-test="person-external"]').exists()).toBe(
      false,
    )
    expect(wrapper.find('[data-test="people-add"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="person-remove-u1"]').exists()).toBe(false)
    expect(api.v1CompanyMembersIndex).not.toHaveBeenCalled()
    await expectNoA11yViolations(wrapper.element)
  })

  it('an owner adds an active member who is not on it yet, and removes someone after confirming', async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(listed(person('u1', 'Ana García')))
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, {
        data: [
          member('m1', 'u1', 'Ana García'),
          member('m2', 'u2', 'Mia Member'),
          member('m3', 'u3', 'Gus Guest', 'external'),
          member('m4', 'u4', 'Off Person', 'member', 'disabled'),
        ],
        meta: { nextCursor: null },
      }),
    )
    vi.mocked(api.v1ProjectsPeopleStore).mockResolvedValue(
      listed(person('u1', 'Ana García'), person('u2', 'Mia Member')),
    )
    vi.mocked(api.v1ProjectsPeopleDestroy).mockResolvedValue(listed(person('u2', 'Mia Member')))
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()

    const offered = wrapper.findAll('[data-test="people-choice"] option').map((o) => o.text())
    expect(offered).toEqual(['Choose a member…', 'Mia Member', 'Gus Guest · External'])
    await wrapper.get('[data-test="people-choice"]').setValue('m2')
    await wrapper.get('[data-test="people-add"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsPeopleStore).toHaveBeenCalledWith('p1', { membershipId: 'm2' })
    expect(wrapper.text()).toContain('Mia Member')
    expect(toastState.toasts[toastState.toasts.length - 1]?.message).toBe(
      'Mia Member added to the project',
    )

    await wrapper.get('[data-test="person-remove-u1"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Remove from the project?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ProjectsPeopleDestroy).toHaveBeenCalledWith('p1', 'u1')
    expect(wrapper.find('[data-test="person-u1"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it("shows the server's reason under the picker", async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(listed())
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, { data: [member('m2', 'u2', 'Mia Member')], meta: { nextCursor: null } }),
    )
    vi.mocked(api.v1ProjectsPeopleStore).mockResolvedValue(
      reply(422, {
        error: {
          code: 'validation_failed',
          message: 'x',
          fields: { membershipId: ['Choose an active member of this company.'] },
        },
      }),
    )
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()
    expect(wrapper.text()).toContain('No one is on this project yet.')
    await wrapper.get('[data-test="people-choice"]').setValue('m2')
    await wrapper.get('[data-test="people-add"]').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Choose an active member of this company.')
  })
})

// P2-02 half 2 walk G1: a co-produced project's people, grouped by company, the owner first.
describe('ProjectPeople: grouped by company', () => {
  const BETA = '0192f0c8-0000-7000-8000-00000000000b'
  const twoCompanies = (...people: ProjectPersonResource[]) =>
    reply(200, {
      data: people,
      meta: {
        companies: [
          { id: ACME, name: 'Acme Films' },
          { id: BETA, name: 'Beta Studio' },
        ],
      },
    })

  it('a heading per company, its people under it, and the owners-and-admins line; removal only for the owner company', async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(
      twoCompanies(person('u1', 'Ana García'), person('u9', 'Berta Beta', false, BETA)),
    )
    vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
      reply(200, { data: [], meta: { nextCursor: null } }),
    )
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()

    const groups = wrapper.findAll('.people__company')
    expect(groups.map((g) => g.get('h3').text())).toEqual(['Acme Films', 'Beta Studio'])
    expect(groups[0]!.find('[data-test="person-u1"]').exists()).toBe(true)
    expect(groups[1]!.find('[data-test="person-u9"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-test="people-managers"]').map((p) => p.text())).toEqual([
      'Owners and admins of Acme Films also see this project.',
      'Owners and admins of Beta Studio also see this project.',
    ])
    expect(wrapper.find('[data-test="person-remove-u1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="person-remove-u9"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('@')
    await expectNoA11yViolations(wrapper.element)
  })

  it('a company with nobody on it still has its heading and line; in Spanish', async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(twoCompanies(person('u1', 'Ana García')))
    const project = detail({
      audience: 'partner_read',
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
    const wrapper = mountUi(ProjectPeople, { props: { project } }, 'es')
    await flushPromises()

    expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['Acme Films', 'Beta Studio'])
    expect(wrapper.findAll('[data-test="people-managers"]')[1]!.text()).toBe(
      'Los propietarios y administradores de Beta Studio también ven este proyecto.',
    )
    expect(wrapper.find('[data-test="people-add"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it('a project with no partner keeps one list with no heading', async () => {
    vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(listed(person('u1', 'Ana García')))
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()

    expect(wrapper.find('h3').exists()).toBe(false)
    expect(wrapper.find('[data-test="people-managers"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="person-u1"]').exists()).toBe(true)
  })
})

describe('PeopleStack', () => {
  it('draws up to four avatars and "+N", and reads the names out', () => {
    const people = ['A One', 'B Two', 'C Three', 'D Four'].map((n, i) =>
      person(`u${i}`, n, i === 3),
    )
    const wrapper = mountUi(PeopleStack, { props: { people, count: 6 } })

    expect(wrapper.findAll('[data-test="avatar"]')).toHaveLength(4)
    expect(wrapper.get('[data-test="people-more"]').text()).toBe('+2')
    expect(wrapper.text()).toContain('6 people on the project: A One, B Two, C Three, D Four')
    expect(wrapper.findAll('.pm-avatar--external')).toHaveLength(1)
    expect(mountUi(PeopleStack, { props: { people: [], count: 0 } }).html()).not.toContain(
      'people-stack',
    )
  })
})

describe('the people filter (D12, AND)', () => {
  it('sends every person ticked as filter[people][]', () => {
    expect(filterParams(filters({ people: ['u1', 'u2'] }))).toEqual({
      'filter[people][]': ['u1', 'u2'],
    })
    expect(filterParams(filters())).toEqual({})
  })

  it('offers the people on visible projects; ticking adds them, unticking removes them', async () => {
    await signedIn()
    vi.mocked(api.v1ProjectsPeople).mockResolvedValue(
      listed(person('u1', 'Ana García'), person('u2', 'Gus Guest', true)),
    )
    const wrapper = mountUi(ProjectFilterBar, {
      props: { filters: filters({ people: ['u1'] }), shown: 3 },
    })
    await flushPromises()
    expect(wrapper.get('[data-test="filter-people"]').text()).toBe('People · 1')

    await wrapper.get('[data-test="filter-people"]').trigger('click')
    await flushPromises()
    const list = document.querySelector('[data-test="filter-people-list"]')
    expect(list?.textContent).toContain('Gus Guest')
    // Walk F1: an external is marked as the picker marks them; a member is not.
    expect(
      document.querySelector('[data-test="filter-person-u2"] label')?.textContent?.trim(),
    ).toBe('Gus Guest · External')
    expect(
      document.querySelector('[data-test="filter-person-u1"] label')?.textContent?.trim(),
    ).toBe('Ana García')
    const boxes = Array.from(
      list?.querySelectorAll('input[type="checkbox"]') ?? [],
    ) as HTMLInputElement[]
    expect(boxes.map((b) => b.checked)).toEqual([true, false])

    boxes[1]?.click()
    boxes[0]?.click()
    await flushPromises()
    expect(wrapper.emitted('change')).toEqual([[{ people: ['u1', 'u2'] }], [{ people: [] }]])
  })

  it('an external has no origin or budget filter', async () => {
    await signedIn('external')
    vi.mocked(api.v1ProjectsPeople).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = mountUi(ProjectFilterBar, {
      props: { filters: filters(), shown: 1, external: true },
    })
    await flushPromises()
    // P2-05 walk F1: origin and budget would be under "More filters"; open it to look.
    await wrapper.get('[data-test="filter-more"]').trigger('click')
    await flushPromises()

    expect(document.querySelector('[data-test="filter-more-panel"]')).not.toBeNull()
    // CH-009 F11c, F11f: the production type is the company's and its partners', not an external's.
    expect(document.querySelector('[data-test="filter-prod-type"]')).toBeNull()
    expect(document.querySelector('[data-test="filter-origin"]')).toBeNull()
    expect(document.querySelector('[data-test="filter-budget"]')).toBeNull()
    expect(wrapper.find('[data-test="filter-format"]').exists()).toBe(true)
    await expectNoA11yViolations(wrapper.element)
  })

  it('counts the filters set under "More filters" on its button (P2-05 walk F1)', async () => {
    await signedIn()
    vi.mocked(api.v1ProjectsPeople).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = mountUi(ProjectFilterBar, {
      props: {
        filters: filters({
          origin: 'internal',
          prodType: 'proprietary',
          archived: true,
          stage: 'idea',
        }),
        shown: 1,
        withStage: true,
      },
    })
    await flushPromises()
    // CH-001 part 4 (Pedram: A): Stage is under "More filters" on the list too, so it is counted
    // with origin, co-production and archived (was: Stage in the bar, not counted, 3).
    expect(wrapper.get('[data-test="filter-more"]').text()).toBe('More filters · 4')
    expect(wrapper.find('[data-test="filter-stage"]').exists()).toBe(false)
    await wrapper.setProps({ filters: filters() })
    expect(wrapper.get('[data-test="filter-more"]').text()).toBe('More filters')
    await wrapper.get('[data-test="filter-more"]').trigger('click')
    await flushPromises()
    const panel = document.querySelector('[data-test="filter-more-panel"]')
    expect(panel?.querySelector('[data-test="filter-archived"]')).not.toBeNull()
    expect(panel?.querySelector('[data-test="filter-stage"]')).not.toBeNull()
    expect(panel?.querySelectorAll('select')).toHaveLength(4)
    await expectNoA11yViolations(document.body)
  })
})
