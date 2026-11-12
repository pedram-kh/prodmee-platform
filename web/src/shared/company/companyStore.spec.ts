import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { getCompany, notifyCompanyLost, setCompany } from '@/api/session'
import { useCompanyStore } from './companyStore'

vi.mock('@/api/generated/prodmee', () => ({ v1MeCompanies: vi.fn() }))

const acme = { id: '0192f0c8-0000-7000-8000-00000000000a', name: 'Acme', role: 'owner' }
const beta = { id: '0192f0c8-0000-7000-8000-00000000000b', name: 'Beta', role: 'member' }

function companies(list: (typeof acme)[]) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue({
    status: 200,
    data: { data: list },
    headers: new Headers(),
  } as Awaited<ReturnType<typeof api.v1MeCompanies>>)
}

describe('companyStore', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1MeCompanies).mockReset()
  })

  it('selects the only company', async () => {
    companies([acme])
    const store = useCompanyStore()

    await store.load()

    expect(store.activeId).toBe(acme.id)
    expect(getCompany()).toBe(acme.id)
  })

  it('does not choose among several companies, and keeps a stored choice that is still valid', async () => {
    companies([acme, beta])
    setCompany(beta.id)
    const store = useCompanyStore()

    await store.load()

    expect(store.activeId).toBe(beta.id)
    expect(store.active?.name).toBe('Beta')
  })

  it('drops a stored id that is no longer in the list', async () => {
    companies([acme, beta])
    setCompany('0192f0c8-0000-7000-8000-0000000000ff')
    const store = useCompanyStore()

    await store.load()

    expect(store.activeId).toBeNull()
    expect(getCompany()).toBeNull()
    expect(store.lost).toBe(true)
  })

  it('reacts to a lost company by clearing it, flagging it and reloading the list', async () => {
    companies([acme, beta])
    setCompany(acme.id)
    const store = useCompanyStore()
    await store.load()
    companies([beta])

    notifyCompanyLost()
    await vi.waitFor(() => expect(store.companies).toHaveLength(1))

    expect(store.activeId).toBe(beta.id)
    expect(store.lost).toBe(true)
  })
})
