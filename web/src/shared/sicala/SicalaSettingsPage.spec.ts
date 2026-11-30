import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SicalaSettingsPage from './SicalaSettingsPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  UpdateCompanyRequestAiModel: {
    'claude-sonnet-5-5': 'claude-sonnet-5-5',
    'claude-opus-5-5': 'claude-opus-5-5',
    'claude-haiku-5-5': 'claude-haiku-5-5',
  },
  v1MeCompanies: vi.fn(),
  v1CompanyShow: vi.fn(),
  v1CompanyUpdate: vi.fn(),
  v1CompanySicalaKeyShow: vi.fn(),
  v1CompanySicalaKeyUpdate: vi.fn(),
  v1CompanySicalaKeyDestroy: vi.fn(),
  v1CompanySicalaUsage: vi.fn(),
  v1CompanySicalaUsageCalls: vi.fn(),
  v1CompanySicalaStatus: vi.fn(),
  v1MeSicalaStatus: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const usage = {
  month: '2026-11',
  capMicros: 50_000_000,
  spentMicros: 12_400_000,
  percent: 24,
  totals: {
    calls: 3,
    inputTokens: 1000,
    outputTokens: 200,
    cacheReadTokens: 5000,
    cacheWriteTokens: 0,
    costMicros: 12_400_000,
  },
  byPerson: [{ userId: 'u1', name: 'Ana García', calls: 3, costMicros: 12_400_000 }],
  byFeature: [{ feature: 'sicala', calls: 3, costMicros: 12_400_000 }],
  byModel: [
    {
      model: 'claude-sonnet-5-5',
      calls: 2,
      inputTokens: 1200,
      outputTokens: 300,
      cacheReadTokens: 5000,
      cacheWriteTokens: 800,
      costMicros: 12_399_000,
    },
    {
      model: 'claude-haiku-5-5',
      calls: 1,
      inputTokens: 150,
      outputTokens: 10,
      cacheReadTokens: 0,
      cacheWriteTokens: 0,
      costMicros: 1_000,
    },
  ],
}

// Recent activity, paged (Pedram's walk): one call per page here, so "Load more" shows.
const call = (name: string, costMicros: number) => ({
  createdAt: new Date().toISOString(),
  feature: 'sicala',
  model: 'claude-sonnet-5-5',
  userId: 'u1',
  name,
  keySource: 'platform',
  inputTokens: 1,
  outputTokens: 1,
  costMicros,
})

async function asRole(role: string) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  setCompany(ACME)
  await useCompanyStore().load()
  vi.mocked(api.v1CompanyShow).mockResolvedValue(
    reply(200, { data: { aiModel: null, aiMonthlyCapUsd: null, sicalaEnabled: true } }),
  )
  vi.mocked(api.v1CompanySicalaKeyShow).mockResolvedValue(
    reply(200, { data: { set: true, last4: 'abcd', updatedAt: '' } }),
  )
  vi.mocked(api.v1CompanySicalaUsage).mockResolvedValue(reply(200, { data: usage }))
  vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(reply(200, { data: { enabled: true } }))
  const wrapper = mountUi(SicalaSettingsPage)
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1CompanySicalaUsageCalls).mockImplementation(async (params) =>
    params?.cursor === 'page-2'
      ? reply(200, { data: [call('Bruno Díaz', 2_000)], meta: { nextCursor: null } })
      : reply(200, { data: [call('Ana García', 1)], meta: { nextCursor: 'page-2' } }),
  )
})

describe('SicalaSettingsPage', () => {
  it('lets an owner choose the model, set the budget and switch Sícala, and shows the key and usage', async () => {
    const wrapper = await asRole('owner')
    expect(wrapper.get('[data-test="sicala-key-state"]').text()).toContain('abcd')
    expect(wrapper.find('[data-test="sicala-key-input"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="sicala-budget"]').text()).toBe('$12.40 of $50.00')
    expect(wrapper.get('[data-test="sicala-calls"]').text()).toBe('3')
    // By model (Pedram's walk, W9): one row per model, with its tokens and cost.
    const byModel = wrapper.get('[data-test="sicala-by-model"]')
    const rows = byModel.findAll('tbody tr').map((r) => r.findAll('td').map((c) => c.text()))
    expect(rows).toEqual([
      ['Claude Sonnet 5.5', '2', '1,200', '300', '5,000', '800', '$12.40'],
      ['Claude Haiku 5.5', '1', '150', '10', '0', '0', '$0.0010'],
    ])
    // Under a cent: four decimals, not "$0.00".
    expect(wrapper.text()).toContain('$0.0000')
    expect(wrapper.text()).not.toContain('$0.00 ')

    vi.mocked(api.v1CompanyUpdate).mockResolvedValue(reply(200, { data: {} }))
    await wrapper.get('[data-test="sicala-model"]').setValue('claude-opus-5-5')
    await wrapper.get('[data-test="sicala-cap"]').setValue('20')
    await wrapper.get('[data-test="sicala-enabled"] [role="switch"]').trigger('click')
    await wrapper.get('[data-test="sicala-settings-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1CompanyUpdate).toHaveBeenCalledWith({
      aiModel: 'claude-opus-5-5',
      aiMonthlyCapUsd: 20,
      sicalaEnabled: false,
    })
    await expectNoA11yViolations(wrapper.element)
  })

  // CH-007 F7 (Pedram 2026-11-30): with the company's costs hidden (the default) the API sends no
  // amount; the page shows counts and percentages and no budget field, and never sends the budget.
  it('with costs hidden: percentages, no money, no budget field; saving sends no budget', async () => {
    const hidden = JSON.parse(
      JSON.stringify(usage, (key, value) =>
        ['capMicros', 'spentMicros', 'costMicros'].includes(key) ? undefined : value,
      ),
    )
    hidden.byPerson[0].sharePercent = 100
    hidden.byFeature[0].sharePercent = 100
    hidden.byModel[0].sharePercent = 100
    hidden.byModel[1].sharePercent = 0
    vi.mocked(api.v1CompanySicalaUsageCalls).mockResolvedValue(
      reply(200, {
        data: [{ ...call('Ana García', 1), costMicros: undefined }],
        meta: { nextCursor: null },
      }),
    )
    const wrapper = await asRole('owner')
    vi.mocked(api.v1CompanyShow).mockResolvedValue(
      reply(200, { data: { aiModel: null, sicalaEnabled: true } }),
    )
    vi.mocked(api.v1CompanySicalaUsage).mockResolvedValue(reply(200, { data: hidden }))
    wrapper.unmount()
    const page = mountUi(SicalaSettingsPage)
    await flushPromises()
    expect(page.get('[data-test="sicala-budget"]').text()).toBe(
      "24% of this month's allowance used",
    )
    expect(page.get('[data-test="sicala-allowance"]').text()).toBe('24%')
    expect(page.find('[data-test="sicala-cap"]').exists()).toBe(false)
    const rows = page
      .get('[data-test="sicala-by-model"]')
      .findAll('tbody tr')
      .map((r) => r.findAll('td').map((c) => c.text()))
    expect(rows).toEqual([
      ['Claude Sonnet 5.5', '2', '1,200', '300', '5,000', '800', '100%'],
      ['Claude Haiku 5.5', '1', '150', '10', '0', '0', '0%'],
    ])
    expect(page.text()).not.toContain('$')
    expect(
      page
        .get('[data-test="sicala-recent"]')
        .findAll('th')
        .map((h) => h.text()),
    ).not.toContain('Cost')

    vi.mocked(api.v1CompanyUpdate).mockResolvedValue(reply(200, { data: {} }))
    await page.get('[data-test="sicala-settings-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1CompanyUpdate).toHaveBeenCalledWith({ aiModel: null, sicalaEnabled: true })
    await expectNoA11yViolations(page.element)
  })

  it('pages Recent activity: Load more adds the next page and goes away after the last', async () => {
    const wrapper = await asRole('owner')
    const people = () =>
      wrapper
        .get('[data-test="sicala-recent"]')
        .findAll('tbody tr')
        .map((r) => r.findAll('td')[2]!.text())
    expect(people()).toEqual(['Ana García'])
    expect(api.v1CompanySicalaUsageCalls).toHaveBeenLastCalledWith(
      expect.objectContaining({ limit: 20 }),
    )

    await wrapper.get('[data-test="sicala-recent-more"]').trigger('click')
    await flushPromises()
    expect(api.v1CompanySicalaUsageCalls).toHaveBeenLastCalledWith(
      expect.objectContaining({ cursor: 'page-2' }),
    )
    expect(people()).toEqual(['Ana García', 'Bruno Díaz'])
    expect(wrapper.find('[data-test="sicala-recent-more"]').exists()).toBe(false)
  })

  it('an admin sees the settings but cannot change the key; a member is refused', async () => {
    const admin = await asRole('admin')
    expect(admin.find('[data-test="sicala-key-input"]').exists()).toBe(false)
    expect(admin.text()).toContain('Only owners can change the key.')
    admin.unmount()

    setActivePinia(createPinia())
    const member = await asRole('member')
    expect(member.find('[data-test="sicala-settings-forbidden"]').exists()).toBe(true)
    expect(api.v1CompanySicalaUsage).not.toHaveBeenCalledTimes(3)
  })

  it('loads once the companies arrive after the page mounted (a direct page load)', async () => {
    vi.mocked(api.v1MeCompanies).mockResolvedValue(
      reply(200, { data: [{ id: ACME, name: 'Acme', role: 'owner', logo: null }] }),
    )
    vi.mocked(api.v1CompanyShow).mockResolvedValue(
      reply(200, { data: { aiModel: null, aiMonthlyCapUsd: null, sicalaEnabled: true } }),
    )
    vi.mocked(api.v1CompanySicalaKeyShow).mockResolvedValue(
      reply(200, { data: { set: false, last4: null, updatedAt: null } }),
    )
    vi.mocked(api.v1CompanySicalaUsage).mockResolvedValue(reply(200, { data: usage }))
    setCompany(ACME)
    const wrapper = mountUi(SicalaSettingsPage)
    await flushPromises()
    expect(api.v1CompanyShow).not.toHaveBeenCalled()
    await useCompanyStore().load()
    await flushPromises()
    expect(api.v1CompanyShow).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-test="sicala-settings-form"]').exists()).toBe(true)
  })
})
