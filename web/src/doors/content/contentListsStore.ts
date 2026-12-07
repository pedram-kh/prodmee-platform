import { defineStore } from 'pinia'
import { ref } from 'vue'

import { v1ContentListsIndex, type ContentListsResource } from '@/api/generated/prodmee'

/*
 * P4 run 3 (V4, Pedram 2026-12-07): the formats and genres writers choose from, managed by the
 * platform admin (Admin → Content lists). Loaded once per session and again after the admin changes
 * them. Until it answers, a code is named by the Slate's own label (the built-ins).
 * - offered(): the visible options, plus the story's current value (a hidden option stays where used);
 * - filters(): Discover's, the visible options plus those a published story still uses;
 * - name(): an option's name in the current language, hidden or not.
 */
export type ListKind = 'format' | 'genre'
export type ListItem = ContentListsResource['formats'][number]

export const useContentListsStore = defineStore('contentLists', () => {
  const formats = ref<ListItem[]>([])
  const genres = ref<ListItem[]>([])
  const loaded = ref(false)
  let pending: Promise<void> | null = null

  function apply(data: ContentListsResource): void {
    formats.value = data.formats
    genres.value = data.genres
    loaded.value = true
  }

  async function load(): Promise<void> {
    try {
      const response = await v1ContentListsIndex()
      if (response.status === 200) apply(response.data.data)
    } catch {
      // The built-in labels stand in until the next load.
    }
  }

  /** Loads once; later calls share the first. */
  function ensure(): Promise<void> {
    if (loaded.value) return Promise.resolve()
    pending ??= load().finally(() => (pending = null))
    return pending
  }

  function items(kind: ListKind): ListItem[] {
    return kind === 'format' ? formats.value : genres.value
  }

  function find(kind: ListKind, code: string): ListItem | undefined {
    return items(kind).find((i) => i.code === code)
  }

  /** The codes offered for a choice: visible ones, and the current value if it is hidden. */
  function offered(kind: ListKind, current?: string | null): ListItem[] {
    return items(kind).filter((i) => !i.hidden || i.code === current)
  }

  /** Discover's filter: visible options and those a published story uses. */
  function filters(kind: ListKind): ListItem[] {
    return items(kind).filter((i) => !i.hidden || i.inUse)
  }

  return { formats, genres, loaded, apply, load, ensure, items, find, offered, filters }
})
