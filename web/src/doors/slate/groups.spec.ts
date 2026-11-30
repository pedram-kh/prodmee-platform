import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { ProjectPersonResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectPeople from './ProjectPeople.vue'
import { detail } from './fixtures'
import { filterParams, type ProjectFilters } from './useProjectFilters'

/*
 * CH-008 (G3, G4, P7 = A): the People tab lists everyone once, those a group brings marked "via
 * Mexico" (or "also via" when on the project themself), and only people on it themself can be
 * removed from it; the project's groups are listed below, owners and admins add and take them off.
 * The board's and list's Group filter sends filter[group].
 */

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1ProjectsPeopleIndex: vi.fn(),
  v1ProjectsPeopleStore: vi.fn(),
  v1ProjectsPeopleDestroy: vi.fn(),
  v1ProjectsGroupsIndex: vi.fn(),
  v1ProjectsGroupsStore: vi.fn(),
  v1ProjectsGroupsDestroy: vi.fn(),
  v1CompanyGroupsIndex: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const person = (
  id: string,
  name: string,
  direct: boolean,
  via: string[] = [],
): ProjectPersonResource => ({
  id,
  name,
  photo: null,
  external: false,
  companyId: ACME,
  direct,
  via,
})
const META = { companies: [{ id: ACME, name: 'Acme' }] }
const MEXICO = { id: 'g-mx', name: 'Mexico', count: 2 }

beforeEach(async () => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  toastState.toasts = []
  confirmState.pending = null
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role: 'owner', logo: null }] }),
  )
  setCompany(ACME)
  const { useCompanyStore } = await import('@/shared/company/companyStore')
  await useCompanyStore().load()
  vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
    reply(200, { data: [], meta: { nextCursor: null } }),
  )
  vi.mocked(api.v1ProjectsPeopleIndex).mockResolvedValue(
    reply(200, {
      data: [
        person('leo', 'Leo', true, ['Mexico']),
        person('mia', 'Mia', false, ['Andes', 'Mexico']),
      ],
      meta: META,
    }),
  )
  vi.mocked(api.v1ProjectsGroupsIndex).mockResolvedValue(reply(200, { data: [MEXICO] }))
  vi.mocked(api.v1CompanyGroupsIndex).mockResolvedValue(
    reply(200, {
      data: [
        { id: 'g-mx', name: 'Mexico', projects: 1, people: [] },
        { id: 'g-es', name: 'Spain', projects: 0, people: [] },
      ],
    }),
  )
})

describe('ProjectPeople with groups (CH-008)', () => {
  it('marks who a group brings, once each; only people on it themself can be removed', async () => {
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()

    expect(wrapper.get('[data-test="person-leo"] [data-test="person-via"]').text()).toBe(
      'also via Mexico',
    )
    expect(wrapper.get('[data-test="person-mia"] [data-test="person-via"]').text()).toBe(
      'via Andes, Mexico',
    )
    expect(wrapper.find('[data-test="person-remove-leo"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="person-remove-mia"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="project-group-Mexico"]').text()).toContain('2 people')
    await expectNoA11yViolations(wrapper.element)
  })

  it('adds a group of the company (only those not on it are offered) and takes one off after asking', async () => {
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()
    const choices = wrapper.findAll('[data-test="groups-choice"] option').map((o) => o.text())
    expect(choices).toEqual(['Choose a group…', 'Spain'])

    vi.mocked(api.v1ProjectsGroupsStore).mockResolvedValue(
      reply(200, { data: [MEXICO, { id: 'g-es', name: 'Spain', count: 0 }] }),
    )
    await wrapper.get('[data-test="groups-choice"]').setValue('g-es')
    await wrapper.get('[data-test="groups-add"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsGroupsStore).toHaveBeenCalledWith(detail().id, { groupId: 'g-es' })
    expect(toastState.toasts.map((t) => t.message)).toContain('Spain added to the project')

    vi.mocked(api.v1ProjectsGroupsDestroy).mockResolvedValue(reply(200, { data: [] }))
    await wrapper
      .get('[data-test="project-group-Mexico"] [data-test="project-group-remove"]')
      .trigger('click')
    await flushPromises()
    expect(api.v1ProjectsGroupsDestroy).not.toHaveBeenCalled()
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ProjectsGroupsDestroy).toHaveBeenCalledWith(detail().id, 'g-mx')
  })

  it('a shared project (403 on its groups) shows no groups block', async () => {
    vi.mocked(api.v1ProjectsGroupsIndex).mockResolvedValue(reply(403, {}))
    const wrapper = mountUi(ProjectPeople, { props: { project: detail() } })
    await flushPromises()
    expect(wrapper.find('[data-test="project-groups"]').exists()).toBe(false)
  })
})

describe('the Group filter (CH-008 G4)', () => {
  it('sends filter[group] when a group is chosen, nothing otherwise', () => {
    const base: ProjectFilters = {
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
    }
    expect(filterParams(base)).toEqual({})
    expect(filterParams({ ...base, group: 'g-mx' })).toEqual({ 'filter[group]': 'g-mx' })
  })
})
