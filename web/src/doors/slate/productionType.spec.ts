import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { mountUi } from '@/test/mount'
import ProjectCard from './ProjectCard.vue'
import ProjectOverview from './ProjectOverview.vue'
import ProjectPartners from './ProjectPartners.vue'
import { card, detail } from './fixtures'
import { filterParams, type ProjectFilters } from './useProjectFilters'

/*
 * CH-009 F11 (Pedram 2026-11-30): the production type. The Details row under Budget (b), the filter
 * that replaced the co-production one (c), the card tag (d), the invite's offer (e).
 */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsPartnersIndex: vi.fn(),
  v1ProjectsPartnersStore: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const NONE: ProjectFilters = {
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

function cardOf(overrides: Parameters<typeof card>[0]) {
  return mountUi(ProjectCard, {
    props: {
      project: card(overrides),
      stages: [],
      canMove: false,
      draggable: false,
      picked: false,
    },
    global: {
      plugins: [
        createAppI18n('en'),
        createRouter({
          history: createMemoryHistory(),
          routes: [
            { path: '/:any(.*)*', component: { render: () => null } },
            { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
          ],
        }),
      ],
    },
  })
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('the production type (CH-009 F11)', () => {
  it('b: Details shows it under Budget; hidden when not sent (an external)', () => {
    const sheet = { title: 'X' } as never
    const shown = mountUi(ProjectOverview, {
      props: { sheet, stage: 'Idea', budget: '—', productionType: 'Co-production' },
    })
    const rows = shown.findAll('[data-test="project-details"] dt').map((d) => d.text())
    expect(rows.slice(-2)).toEqual(['Budget', 'Production type'])
    expect(shown.get('[data-test="project-details"]').text()).toContain('Co-production')

    const hidden = mountUi(ProjectOverview, { props: { sheet, stage: 'Idea' } })
    expect(hidden.text()).not.toContain('Production type')
  })

  it('c: the filter sends filter[prodType]; the old co-production filter is gone', () => {
    expect(filterParams({ ...NONE, prodType: 'service' })).toEqual({
      'filter[prodType]': 'service',
    })
    expect(Object.keys(filterParams({ ...NONE, prodType: 'coproduction' }))).not.toContain(
      'filter[coprod]',
    )
  })

  it.each([
    ['coproduction', 'Coprod'],
    ['service', 'Service'],
  ])('d: a %s card is tagged "%s"', (productionType, tag) => {
    const wrapper = cardOf({ productionType })
    expect(wrapper.get('[data-test="card-coprod"]').text()).toBe(tag)
  })

  it('d: a Proprietary card, or one shared but Proprietary, has no tag', () => {
    const wrapper = cardOf({ productionType: 'proprietary', coprod: true })
    expect(wrapper.find('[data-test="card-coprod"]').exists()).toBe(false)
  })

  it('CH-011 X9: a partner company actively on it adds a partner icon, named by the partners, beside the type tag', () => {
    const wrapper = cardOf({
      productionType: 'service',
      coprod: true,
      partners: [
        { id: 'c2', name: 'Beta Studio' },
        { id: 'c3', name: 'Gamma Films' },
      ],
    })
    const mark = wrapper.get('[data-test="partners-mark"]')
    expect(wrapper.get('[data-test="card-coprod"]').text()).toBe('Service')
    expect(mark.attributes('title')).toBe('Co-produced with Beta Studio, Gamma Films')
    expect(mark.attributes('aria-label')).toBe('Co-produced with Beta Studio, Gamma Films')
    expect(mark.attributes('role')).toBe('img')
  })

  it('CH-011 X9: no partner on it, no icon (the type tag alone)', () => {
    const wrapper = cardOf({ productionType: 'coproduction', partners: [] })
    expect(wrapper.find('[data-test="partners-mark"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="card-coprod"]').text()).toBe('Coprod')
  })

  it('e: inviting to a Proprietary project offers Co-production, ticked; unticked sends false', async () => {
    vi.mocked(api.v1ProjectsPartnersIndex).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1ProjectsPartnersStore).mockResolvedValue(reply(201, { data: [] }))
    const wrapper = mountUi(ProjectPartners, { props: { project: detail() } })
    await flushPromises()
    const box = wrapper.get<HTMLInputElement>('[data-test="partner-invite-set-coproduction"] input')
    expect(box.element.checked).toBe(true)
    await box.setValue(false)
    await wrapper.get('[data-test="partner-invite-code"]').setValue('aaaa-bbbb-cccc')
    await wrapper.get('[data-test="partner-invite"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsPartnersStore).toHaveBeenCalledWith(detail().id, {
      code: 'aaaa-bbbb-cccc',
      access: 'read',
      setCoproduction: false,
    })
  })

  it('e: a project already Co-production or Service is not offered the box, and sends nothing', async () => {
    vi.mocked(api.v1ProjectsPartnersIndex).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1ProjectsPartnersStore).mockResolvedValue(reply(201, { data: [] }))
    const wrapper = mountUi(ProjectPartners, {
      props: { project: detail({ productionType: 'service' }) },
    })
    await flushPromises()
    expect(wrapper.find('[data-test="partner-invite-set-coproduction"]').exists()).toBe(false)
    await wrapper.get('[data-test="partner-invite-code"]').setValue('aaaa-bbbb-cccc')
    await wrapper.get('[data-test="partner-invite"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsPartnersStore).toHaveBeenCalledWith(detail().id, {
      code: 'aaaa-bbbb-cccc',
      access: 'read',
    })
  })
})
