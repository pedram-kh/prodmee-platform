import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { mountUi } from '@/test/mount'
import BoardPage from './BoardPage.vue'

/* P2-02 half 2 review R7 (P2-01 P7 = A): an external has Projects, not the Board, even by address. */

vi.mock('@/api/generated/prodmee', async (original) => {
  const real = await original<Record<string, unknown>>()
  const failed = { status: 0, data: {}, headers: new Headers() }
  return Object.fromEntries(
    Object.entries(real).map(([k, v]) => [
      k,
      typeof v === 'function' && k.startsWith('v1') ? vi.fn().mockResolvedValue(failed) : v,
    ]),
  )
})

const ACME = '0192f0c8-0000-7000-8000-00000000000a'

async function as(role: string) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue({
    status: 200,
    data: { data: [{ id: ACME, name: 'Acme', role, logo: null }] },
    headers: new Headers(),
  } as never)
  setCompany(ACME)
  await useCompanyStore().load()
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
})

describe('BoardPage and externals (R7)', () => {
  it('an external opening the board by its address is sent to Projects; the board is not loaded', async () => {
    await as('external')
    const wrapper = mountUi(BoardPage)
    await flushPromises()

    expect(wrapper.vm.$router.currentRoute.value.path).toBe('/projects')
    expect(api.v1ProjectsIndex).not.toHaveBeenCalled()
  })

  it('a member stays on the board, and is sent to Projects on switching to a company where they are external', async () => {
    await as('member')
    const wrapper = mountUi(BoardPage)
    await flushPromises()

    expect(wrapper.vm.$router.currentRoute.value.path).not.toBe('/projects')
    expect(api.v1ProjectsIndex).toHaveBeenCalled()

    useCompanyStore().companies = [
      { id: ACME, name: 'Acme', role: 'external', logo: null },
    ] as never
    await flushPromises()
    expect(wrapper.vm.$router.currentRoute.value.path).toBe('/projects')
  })
})
