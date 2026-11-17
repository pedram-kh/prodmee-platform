import { reactive } from 'vue'

/*
 * Values auto-fill suggested (P2-03 re-walk fix X1). A field counts as suggested while the form
 * still holds exactly the suggested value: editing it clears the mark, and so does saving (clear).
 */
export function useSuggestions<K extends string>(form: Record<K, string>) {
  const values = reactive({}) as Partial<Record<K, string>>

  return {
    mark(key: K, value: string): void {
      values[key] = value
    },
    /** Whether the field still holds what Sícala suggested. */
    is(key: K): boolean {
      const value = values[key]
      return value !== undefined && form[key] === value
    },
    clear(): void {
      for (const key of Object.keys(values) as K[]) delete values[key]
    },
  }
}
