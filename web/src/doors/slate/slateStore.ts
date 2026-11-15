import { defineStore } from 'pinia'
import { ref } from 'vue'

import {
  v1SlateMeta,
  v1SlateOptionsIndex,
  type ProjectOptionResource,
  type V1SlateMeta200Data,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'

export type SlateMeta = V1SlateMeta200Data
export type ProjectOption = ProjectOptionResource

/**
 * The Slate's lists (P2-01): the built-in codes (stages, formats, genres, budgets, origins, the
 * checklist) from /slate/meta, once; and the current company's own formats and genres (C7), per
 * company, reloaded after a change in Settings.
 */
export const useSlateStore = defineStore('slate', () => {
  const company = useCompanyStore()
  const meta = ref<SlateMeta | null>(null)
  const formats = ref<ProjectOption[]>([])
  const genres = ref<ProjectOption[]>([])
  const optionsOf = ref<string | null>(null)
  /**
   * Where a project page's back button returns (walk F5): the board or the list the person came
   * from, with its filters. Null on a direct load: the board.
   */
  const returnTo = ref<{ kind: 'board' | 'projects'; path: string } | null>(null)

  async function loadMeta(): Promise<SlateMeta | null> {
    if (meta.value) return meta.value
    const response = await v1SlateMeta()
    if (response.status === 200) meta.value = response.data.data
    return meta.value
  }

  /** The company's own options; `force` after a change. Empty for someone who cannot read them. */
  async function loadOptions(force = false): Promise<void> {
    const id = company.activeId
    if (!id || (!force && optionsOf.value === id)) return
    const response = await v1SlateOptionsIndex()
    if (company.activeId !== id) return
    optionsOf.value = id
    if (response.status === 200) {
      formats.value = response.data.data.formats
      genres.value = response.data.data.genres
    } else {
      formats.value = []
      genres.value = []
    }
  }

  async function load(): Promise<void> {
    await Promise.all([loadMeta(), loadOptions()])
  }

  return { meta, formats, genres, returnTo, load, loadMeta, loadOptions }
})
