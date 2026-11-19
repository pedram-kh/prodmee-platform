import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { BudgetResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectBudget from './ProjectBudget.vue'
import { detail } from './fixtures'

/* P2-05 B-S2: the budget plan (DB-2, DB-3, QB2 = B, QB10, QB11). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsBudgetShow: vi.fn(),
  v1ProjectsBudgetCurrency: vi.fn(),
  v1ProjectsBudgetStandard: vi.fn(),
  v1ProjectsBudgetCategoriesStore: vi.fn(),
  v1ProjectsBudgetItemsStore: vi.fn(),
  v1ProjectsBudgetItemsUpdate: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

const plan = (over: Partial<BudgetResource> = {}): BudgetResource => ({
  currency: 'EUR',
  exponent: 2,
  budgetMinor: 1000000,
  spentMinor: 1250000,
  categories: [
    {
      id: 'c1',
      name: 'Cast',
      linkedList: 'cast',
      budgetMinor: 1000000,
      spentMinor: 1250000,
      linkedMinor: 250000,
      items: [{ id: 'i1', label: 'Lead', budgetMinor: 1000000, spentMinor: 1000000 }],
    },
  ],
  can: { edit: true },
  ...over,
})

async function mountBudget(data: BudgetResource) {
  vi.mocked(api.v1ProjectsBudgetShow).mockResolvedValue(reply(200, { data }))
  const wrapper = mountUi(ProjectBudget, { props: { project: detail() } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
  toastState.toasts = []
})

describe('ProjectBudget', () => {
  it('shows spent against budget in the plan currency, over budget, and the linked pre-production cost', async () => {
    const wrapper = await mountBudget(plan())
    expect(wrapper.get('[data-test="budget-total"]').text()).toBe('€12,500.00 / €10,000.00 · 125%')
    expect(wrapper.get('[data-test="budget-category-figure"]').text()).toBe(
      '€12,500.00 / €10,000.00',
    )
    expect(wrapper.text()).toContain('€2,500.00 over')
    expect(wrapper.get('[data-test="budget-linked"]').text()).toContain(
      'Linked to the Cast list: €2,500.00 from pre-production',
    )
    expect(wrapper.find('.depth__bar--over').exists()).toBe(true)
    await expectNoA11yViolations(wrapper.element)
  })

  it('a reader (a partner, QB2 = B) sees the figures and no controls', async () => {
    const wrapper = await mountBudget(plan({ can: { edit: false } }))
    expect(wrapper.find('[data-test="budget-currency"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="budget-standard"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="budget-item-open"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="budget-item-budget"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="budget-item"]').text()).toContain('€10,000.00 / €10,000.00')
  })

  it('a new line is sent in minor units; a typed amount that is not a number is refused', async () => {
    const wrapper = await mountBudget(plan())
    vi.mocked(api.v1ProjectsBudgetItemsStore).mockResolvedValue(reply(200, { data: plan() }))
    expect(wrapper.find('[data-test="budget-item-form"]').exists()).toBe(false)
    await wrapper.get('[data-test="budget-item-open"]').trigger('click')
    await wrapper.get('[data-test="budget-item-label"]').setValue('Support')
    await wrapper.get('[data-test="budget-item-new-budget"]').setValue('1.500,50')
    await wrapper.get('[data-test="budget-item-new-spent"]').setValue('19.99')
    await wrapper.get('[data-test="budget-item-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsBudgetItemsStore).toHaveBeenCalledWith('p1', 'c1', {
      label: 'Support',
      budgetMinor: 150050,
      spentMinor: 1999,
    })

    await wrapper.get('[data-test="budget-item-open"]').trigger('click')
    await wrapper.get('[data-test="budget-item-label"]').setValue('Bad')
    await wrapper.get('[data-test="budget-item-new-budget"]').setValue('lots')
    await wrapper.get('[data-test="budget-item-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsBudgetItemsStore).toHaveBeenCalledTimes(1)
    expect(toastState.toasts.map((x) => x.message)).toContain(
      'Type an amount as a number, e.g. 1500.50.',
    )
  })

  it('CLP has no decimals; changing the currency asks the server and shows its answer', async () => {
    const wrapper = await mountBudget(
      plan({ currency: null, categories: [], budgetMinor: 0, spentMinor: 0 }),
    )
    expect(wrapper.get('[data-test="budget-empty"]').text()).toContain('load the standard list')
    vi.mocked(api.v1ProjectsBudgetCurrency).mockResolvedValue(
      reply(200, {
        data: plan({
          currency: 'CLP',
          exponent: 0,
          budgetMinor: 1500000,
          spentMinor: 0,
          categories: [],
        }),
      }),
    )
    await wrapper.get('select[data-test="budget-currency"]').setValue('CLP')
    await flushPromises()
    expect(api.v1ProjectsBudgetCurrency).toHaveBeenCalledWith('p1', { currency: 'CLP' })
    expect(wrapper.get('[data-test="budget-total"]').text().replace(/ /g, ' ')).toBe(
      'CLP 0 / CLP 1,500,000 · 0%',
    )
  })
})
