import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { v1MeCompanies, type V1MeCompanies200DataItem } from '@/api/generated/prodmee'
import { clearCompany, getCompany, onCompanyLost, setCompany } from '@/api/session'

export type CompanyChoice = V1MeCompanies200DataItem

/**
 * The companies the user belongs to and the active one (P1-02, D9). The active company is stored
 * in localStorage and sent as X-Company by src/api/http.ts; nothing else sends it.
 */
export const useCompanyStore = defineStore('company', () => {
  const companies = ref<CompanyChoice[]>([])
  const activeId = ref<string | null>(getCompany())
  const loaded = ref(false)
  /** The API refused the stored company (disabled, removed); the page says so once. */
  const lost = ref(false)

  const active = computed(() => companies.value.find((c) => c.id === activeId.value) ?? null)

  function choose(id: string): void {
    setCompany(id)
    activeId.value = id
  }

  /** The user picks a company: any earlier "lost access" notice is no longer relevant. */
  function select(id: string): void {
    choose(id)
    lost.value = false
  }

  function reset(): void {
    clearCompany()
    companies.value = []
    activeId.value = null
    loaded.value = false
    lost.value = false
  }

  /** Loads the switcher list; keeps the stored choice only if it is still in it. */
  async function load(): Promise<void> {
    const response = await v1MeCompanies()
    if (response.status !== 200) return
    companies.value = response.data.data
    loaded.value = true

    // A stored company that is no longer in the list (membership disabled, company gone): say so.
    if (activeId.value && !companies.value.some((c) => c.id === activeId.value)) {
      clearCompany()
      activeId.value = null
      lost.value = true
    }
    const only = companies.value.length === 1 ? companies.value[0] : undefined
    if (!activeId.value && only) {
      choose(only.id)
    }
  }

  // A 403 company_access_denied: the stored company is no longer ours (D8).
  onCompanyLost(() => {
    activeId.value = null
    lost.value = true
    void load()
  })

  return { companies, activeId, active, loaded, lost, select, reset, load }
})
