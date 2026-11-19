import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { TalentCandidateResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectShortlist from './ProjectShortlist.vue'
import { detail } from './fixtures'

/* P2-05 B-S3: the talent shortlist (QB1 = B, QB12 = B, DB-14). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsShortlistIndex: vi.fn(),
  v1ProjectsShortlistStore: vi.fn(),
  v1ProjectsShortlistUpdate: vi.fn(),
  v1ProjectsShortlistDestroy: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const name = (over: Partial<TalentCandidateResource> = {}): TalentCandidateResource => ({
  id: 'n1',
  category: 'cast',
  name: 'Ana Torres',
  role: 'Lead',
  status: 'contacted',
  note: null,
  source: 'person',
  can: { edit: true, remove: true },
  ...over,
})

async function mountList(list: TalentCandidateResource[], edit = true) {
  vi.mocked(api.v1ProjectsShortlistIndex).mockResolvedValue(reply(200, { data: list }))
  const project = detail({ can: { ...detail().can, seeShortlist: true, editShortlist: edit } })
  const wrapper = mountUi(ProjectShortlist, { props: { project } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('ProjectShortlist', () => {
  it('groups names by director, cast and producer; the status is a menu (QB12 = B)', async () => {
    const wrapper = await mountList([
      name(),
      name({ id: 'n2', category: 'director', name: 'Lucía', role: null, note: 'Loved it' }),
    ])
    expect(wrapper.get('[data-test="shortlist-director"]').text()).toContain('Lucía')
    expect(wrapper.get('[data-test="shortlist-director"]').text()).toContain('Loved it')
    expect(wrapper.get('[data-test="shortlist-cast"]').text()).toContain('Ana Torres')
    expect(wrapper.get('[data-test="shortlist-producer"]').text()).toContain('No names yet.')

    vi.mocked(api.v1ProjectsShortlistUpdate).mockResolvedValue(
      reply(200, { data: name({ status: 'attached' }) }),
    )
    const menu = wrapper.get('[data-test="shortlist-cast"] select[data-test="shortlist-status"]')
    expect(menu.attributes('aria-label')).toBe('Status of Ana Torres')
    expect(menu.findAll('option').map((o) => o.text())).toEqual([
      'Potential',
      'Contacted',
      'Interested',
      'Attached',
      'Passed',
    ])
    await menu.setValue('attached')
    await flushPromises()
    expect(api.v1ProjectsShortlistUpdate).toHaveBeenCalledWith('p1', 'n1', { status: 'attached' })
    await expectNoA11yViolations(wrapper.element)
  })

  it('a reader sees the status as a badge, no forms; an AI suggestion is marked; remove only where allowed', async () => {
    const wrapper = await mountList(
      [
        name({ can: { edit: false, remove: false } }),
        name({ id: 'n2', source: 'ai', can: { edit: false, remove: false } }),
      ],
      false,
    )
    expect(wrapper.find('[data-test="shortlist-status"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="shortlist-status-read"]').text()).toBe('Contacted')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('[data-test="shortlist-remove"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="shortlist-ai"]').text()).toBe('AI suggestion — verify')
  })

  it('adds a name to its category', async () => {
    const wrapper = await mountList([])
    vi.mocked(api.v1ProjectsShortlistStore).mockResolvedValue(reply(201, { data: name() }))
    const form = wrapper.get('[data-test="shortlist-form-producer"]')
    await form.get('[data-test="shortlist-new-name"]').setValue('Pablo')
    await form.trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsShortlistStore).toHaveBeenCalledWith('p1', {
      category: 'producer',
      name: 'Pablo',
      role: null,
    })
  })
})
