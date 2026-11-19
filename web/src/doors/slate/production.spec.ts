import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { DocumentResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectProduction from './ProjectProduction.vue'
import { detail } from './fixtures'

/* P2-05 B-S5: production documents (QB4 = B, QB5 = C, DB-4). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsDocumentsIndex: vi.fn(),
  v1ProjectsDocumentsUpdate: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const doc = (over: Partial<DocumentResource>): DocumentResource =>
  ({
    id: 'd1',
    collection: 'dailies',
    label: null,
    name: 'Day 1.pdf',
    kind: 'pdf',
    sizeBytes: 1024,
    pages: 1,
    status: 'ready',
    aiReadable: true,
    addedAt: '2026-11-19T10:00:00Z',
    addedBy: null,
    pinned: false,
    current: false,
    can: { manage: true, remove: false },
    ...over,
  }) as DocumentResource

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('ProjectProduction', () => {
  it('dailies have no move buttons; shooting plans show Current or Superseded and pin', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      reply(200, {
        data: [
          doc({ id: 'd2', name: 'Day 2.pdf' }),
          doc({ id: 'd1' }),
          doc({ id: 'p2', collection: 'shooting_plans', name: 'Plan v2.pdf', current: true }),
          doc({ id: 'p1', collection: 'shooting_plans', name: 'Plan v1.pdf' }),
        ],
        meta: {
          collections: [
            { key: 'dailies', types: ['application/pdf'], limit: 200 },
            { key: 'shooting_plans', types: ['application/pdf'], limit: 20 },
          ],
          perCollection: 20,
        },
      }),
    )
    const project = detail({ can: { ...detail().can, manageDocuments: true } })
    const wrapper = mountUi(ProjectProduction, { props: { project } })
    await flushPromises()

    expect(api.v1ProjectsDocumentsIndex).toHaveBeenCalledWith('p1', { section: 'production' })
    expect(wrapper.text()).toContain('Production')
    expect(wrapper.text()).toContain('Daily reports')
    expect(wrapper.find('[data-test="document-up"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="document-down"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="document-remove"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="document-p2"] [data-test="document-current"]').text()).toBe(
      'Current',
    )
    expect(wrapper.get('[data-test="document-p1"] [data-test="document-superseded"]').text()).toBe(
      'Superseded',
    )
    await expectNoA11yViolations(wrapper.element)

    vi.mocked(api.v1ProjectsDocumentsUpdate).mockResolvedValue(reply(204))
    const pin = wrapper.get('[data-test="document-p1"] [data-test="document-pin"]')
    expect(pin.attributes('aria-label')).toBe('Pin Plan v1.pdf as the current plan')
    await pin.trigger('click')
    await flushPromises()
    expect(api.v1ProjectsDocumentsUpdate).toHaveBeenCalledWith('p1', 'p1', { pinned: true })
  })
})
