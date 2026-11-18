import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { BuyerResource, PitchResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SalesPage from './SalesPage.vue'
import { card } from './fixtures'

/* P2-04, the web: the sales pipeline and the buyers (QA2, QA12). */

vi.mock('@/api/generated/prodmee', () => ({
  v1PitchesIndex: vi.fn(),
  v1PitchesStore: vi.fn(),
  v1PitchesUpdate: vi.fn(),
  v1PitchesDestroy: vi.fn(),
  v1BuyersIndex: vi.fn(),
  v1BuyersStore: vi.fn(),
  v1BuyersUpdate: vi.fn(),
  v1BuyersDestroy: vi.fn(),
  v1ProjectsIndex: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const pitch = (over: Partial<PitchResource> = {}): PitchResource => ({
  id: 'p1',
  project: { id: 'pr1', title: 'Costa Norte' },
  buyer: { id: 'b1', platform: 'Netflix' },
  status: 'sent',
  lastContactOn: '2026-11-10',
  nextStep: 'Call back',
  statusChangedAt: '2026-11-10T10:00:00Z',
  createdAt: '2026-11-01T10:00:00Z',
  can: { edit: true, delete: true },
  ...over,
})
const buyer = (over: Partial<BuyerResource> = {}): BuyerResource => ({
  id: 'b1',
  platform: 'Netflix',
  contact: 'Ana',
  contactRole: 'Head of drama',
  territory: 'Spain',
  notes: null,
  pitchCount: 1,
  can: { edit: true, delete: false },
  ...over,
})

async function mountAs(role: string) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  await useCompanyStore().load()
  const wrapper = mountUi(SalesPage)
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany(ACME)
  vi.clearAllMocks()
  toastState.toasts = []
  vi.mocked(api.v1PitchesIndex).mockResolvedValue(reply(200, { data: [pitch()] }))
  vi.mocked(api.v1BuyersIndex).mockResolvedValue(reply(200, { data: [buyer()] }))
  vi.mocked(api.v1ProjectsIndex).mockResolvedValue(
    reply(200, {
      data: [
        card({ id: 'pr1', title: 'Costa Norte' }),
        card({ id: 'pr2', title: 'Shared', audience: 'partner_edit' }),
      ],
      meta: { nextCursor: null },
    }),
  )
})

describe('SalesPage', () => {
  it('shows six status columns with the pitch in its column, and moves it with the status menu', async () => {
    vi.mocked(api.v1PitchesUpdate).mockResolvedValue(
      reply(200, { data: pitch({ status: 'negotiation' }) }),
    )
    const wrapper = await mountAs('member')

    expect(wrapper.findAll('[data-test^="sales-col-"]')).toHaveLength(6)
    expect(wrapper.get('[data-test="sales-col-sent"]').text()).toContain('Costa Norte')
    expect(wrapper.get('[data-test="sales-col-sent"]').text()).toContain('Netflix')

    await wrapper.get('[data-test="pitch-status"]').setValue('negotiation')
    await flushPromises()
    expect(api.v1PitchesUpdate).toHaveBeenCalledWith('p1', { status: 'negotiation' })
    expect(wrapper.get('[data-test="sales-col-negotiation"]').text()).toContain('Costa Norte')
    await expectNoA11yViolations(document.body)
  })

  it('moves a pitch with the keyboard: Space, Right, Space', async () => {
    vi.mocked(api.v1PitchesUpdate).mockResolvedValue(
      reply(200, { data: pitch({ status: 'in_review' }) }),
    )
    const wrapper = await mountAs('owner')
    const open = wrapper.get('[data-test="pitch-open"]')

    await open.trigger('keydown', { key: ' ' })
    await open.trigger('keydown', { key: 'ArrowRight' })
    await open.trigger('keydown', { key: ' ' })
    await flushPromises()

    expect(api.v1PitchesUpdate).toHaveBeenCalledWith('p1', { status: 'in_review' })
  })

  it('a project shared by a partner is never offered for a pitch (QA3 = B)', async () => {
    const wrapper = await mountAs('owner')
    await wrapper.get('[data-test="new-pitch"]').trigger('click')
    await flushPromises()

    const options = [...document.querySelectorAll('[data-test="pitch-project"] option')].map(
      (o) => o.textContent,
    )
    expect(options).toEqual(['Costa Norte'])
  })

  it('an external is sent home and never loads sales', async () => {
    await mountAs('external')

    expect(api.v1PitchesIndex).not.toHaveBeenCalled()
    expect(api.v1BuyersIndex).not.toHaveBeenCalled()
  })
})
