import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import HomePage from './HomePage.vue'

vi.mock('@/api/generated/prodmee', () => ({ v1MeCompanies: vi.fn() }))

const ana = {
  id: 'u1',
  email: 'ana@example.test',
  name: 'Ana',
  accountName: 'Ana',
  locale: 'en' as const,
  platformRole: 'none' as const,
  timeZone: null,
  // P4: no writer persona (the API sends null; the generated client types the field as a string).
  writer: null,
  contentEnabled: true,
}
const acme = { id: '0192f0c8-0000-7000-8000-00000000000a', name: 'Acme', role: 'owner' }

function companies(list: (typeof acme)[]) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue({
    status: 200,
    data: { data: list },
    headers: new Headers(),
  } as Awaited<ReturnType<typeof api.v1MeCompanies>>)
}

describe('HomePage', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    setToken('uuid|prodmee_t')
    useAuthStore().user = ana
    vi.clearAllMocks()
  })

  it('greets the user and names the active company', async () => {
    companies([acme])
    await useCompanyStore().load()
    const wrapper = mountUi(HomePage)
    await flushPromises()

    expect(wrapper.get('[data-test="greeting"]').text()).toBe('Hello, Ana')
    expect(wrapper.get('[data-test="home-company"]').text()).toBe('Acme · Owner')
    expect(wrapper.find('[data-test="no-company"]').exists()).toBe(false)
    expect(wrapper.get('h1').text()).toBe('Home')
    await expectNoA11yViolations(document.body)
  })

  it('shows the no-company state when the user is in no company', async () => {
    companies([])
    await useCompanyStore().load()
    const wrapper = mountUi(HomePage)
    await flushPromises()

    expect(wrapper.get('[data-test="no-company"]').text()).toContain('You are not in a company yet')
    await expectNoA11yViolations(document.body)
  })

  it('says so when the stored company is no longer available', async () => {
    setCompany('0192f0c8-0000-7000-8000-0000000000ff')
    companies([])
    await useCompanyStore().load()
    const wrapper = mountUi(HomePage, {}, 'es')
    await flushPromises()

    expect(wrapper.get('[data-test="company-lost"]').text()).toBe(
      'Ya no tienes acceso a esa empresa.',
    )
    expect(wrapper.get('[data-test="company-lost"]').attributes('role')).toBe('alert')
  })
})
