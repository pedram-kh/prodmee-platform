import { computed, ref, type Ref } from 'vue'

import { useAuthStore } from '@/shared/auth/authStore'
import { collapsedLists as lists } from './collapsedLists'

/**
 * Which columns of a board this person has collapsed (CH-011 X7, Pedram 2026-12-06): remembered per
 * person in this browser (localStorage, one key per board and person). Storage may be refused (a
 * private window, a full quota): reading then falls back to the board's defaults and writing is
 * skipped, so the board always works. One shared list per key, so the board and its page (the
 * Slate's Archived column is opened by the page) never overwrite each other's choices.
 */
function read(key: string, defaults: string[]): string[] {
  try {
    const raw = localStorage.getItem(key)
    if (raw === null) return [...defaults]
    const parsed: unknown = JSON.parse(raw)
    return Array.isArray(parsed)
      ? parsed.filter((x): x is string => typeof x === 'string')
      : [...defaults]
  } catch {
    return [...defaults]
  }
}

export function useCollapsedColumns(board: 'tasks' | 'slate', defaults: string[] = []) {
  const auth = useAuthStore()
  const key = computed(() => `prodmee.board.${board}.collapsed.${auth.user?.id ?? 'anonymous'}`)
  const list = (): Ref<string[]> => {
    let found = lists.get(key.value)
    if (!found) {
      found = ref(read(key.value, defaults))
      lists.set(key.value, found)
    }
    return found
  }
  const isCollapsed = (column: string): boolean => list().value.includes(column)
  function toggle(column: string): void {
    const current = list()
    current.value = isCollapsed(column)
      ? current.value.filter((c) => c !== column)
      : [...current.value, column]
    try {
      localStorage.setItem(key.value, JSON.stringify(current.value))
    } catch {
      // Not remembered: the choice holds until the page is left.
    }
  }
  return { isCollapsed, toggle }
}
