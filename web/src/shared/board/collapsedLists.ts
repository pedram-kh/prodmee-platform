import type { Ref } from 'vue'

/**
 * The boards' collapsed-column lists, one per storage key (CH-011 X7; useCollapsedColumns). Its own
 * module with no imports, so the test setup can forget them between tests without loading the app.
 */
export const collapsedLists = new Map<string, Ref<string[]>>()

/** Tests only: forget the shared lists (localStorage is cleared by the test itself). */
export function resetCollapsedColumns(): void {
  collapsedLists.clear()
}
