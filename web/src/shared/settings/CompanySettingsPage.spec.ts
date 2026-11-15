import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import CompanySettingsPage from './CompanySettingsPage.vue'

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1MeCompanies: vi.fn(),
  v1CompanyShow: vi.fn(),
  v1CompanyUpdate: vi.fn(),
  v1CompanyLogoUploadsStore: vi.fn(),
  v1CompanyLogoUploadsConfirm: vi.fn(),
  v1CompanyLogoUploadsShow: vi.fn(),
  v1CompanyLogoDestroy: vi.fn(),
  // P2-01 (C7): the page includes the company's own project formats and genres.
  v1SlateMeta: vi.fn(),
  v1SlateOptionsIndex: vi.fn(),
  // P2-02 half 2 (D7): the page includes the company's partner code.
  v1CompanyPartnerCodeShow: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const acme = {
  id: ACME,
  name: 'Acme',
  defaultLocale: 'en',
  defaultCurrency: 'EUR',
  myRole: 'owner',
  logo: null,
}

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

async function mountAs(role: string) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  vi.mocked(api.v1CompanyShow).mockResolvedValue(reply(200, { data: { ...acme, myRole: role } }))
  setCompany(ACME)
  await useCompanyStore().load()
  const wrapper = mountUi(CompanySettingsPage)
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  vi.mocked(api.v1SlateMeta).mockResolvedValue({
    status: 200,
    data: {
      data: {
        stages: [],
        formats: ['series'],
        genres: ['drama'],
        budgetTiers: [],
        origins: [],
        checklist: [],
        limits: { linksPerProject: 50, optionsPerKind: 50, board: 500 },
      },
    },
    headers: new Headers(),
  } as never)
  vi.mocked(api.v1SlateOptionsIndex).mockResolvedValue({
    status: 200,
    data: { data: { formats: [], genres: [] } },
    headers: new Headers(),
  } as never)
  vi.mocked(api.v1CompanyPartnerCodeShow).mockResolvedValue({
    status: 200,
    data: { data: { code: null } },
    headers: new Headers(),
  } as never)
})

describe('CompanySettingsPage', () => {
  it('is offered to owners and admins only', async () => {
    for (const role of ['member', 'external']) {
      const wrapper = await mountAs(role)
      expect(wrapper.find('[data-test="settings-forbidden"]').exists()).toBe(true)
      expect(wrapper.find('[data-test="settings-form"]').exists()).toBe(false)
      expect(api.v1CompanyShow).not.toHaveBeenCalled()
      wrapper.unmount()
    }

    for (const role of ['owner', 'admin']) {
      const wrapper = await mountAs(role)
      expect((wrapper.get('[data-test="settings-name"]').element as HTMLInputElement).value).toBe(
        'Acme',
      )
      expect(wrapper.text()).toContain('Upload logo')
      wrapper.unmount()
    }
  })

  it('saves the name, language and currency, and shows server field errors', async () => {
    const wrapper = await mountAs('owner')
    await wrapper.get('[data-test="settings-name"]').setValue('Acme Films')
    await wrapper.get('[data-test="settings-currency"]').setValue('MXN')
    vi.mocked(api.v1CompanyUpdate).mockResolvedValue(
      reply(200, { data: { ...acme, name: 'Acme Films', defaultCurrency: 'MXN' } }),
    )
    await wrapper.get('[data-test="settings-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1CompanyUpdate).toHaveBeenCalledWith({
      name: 'Acme Films',
      defaultLocale: 'en',
      defaultCurrency: 'MXN',
    })

    vi.mocked(api.v1CompanyUpdate).mockResolvedValue(
      reply(422, {
        error: {
          code: 'validation_failed',
          message: 'x',
          fields: { name: ['The name field is required.'] },
        },
      }),
    )
    await wrapper.get('[data-test="settings-name"]').setValue('')
    await wrapper.get('[data-test="settings-form"]').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('The name field is required.')
    await expectNoA11yViolations(document.body)
  })
})
