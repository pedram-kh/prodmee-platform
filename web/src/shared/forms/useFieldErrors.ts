import { ref } from 'vue'

/**
 * The server's own field messages, shown under the fields of a form (P1-04, D9: P1-03 P15 option
 * B). The API's 422 envelope carries `error.fields`: field path → messages, already translated
 * into the request's language. Only the first message of each field is shown.
 */
export function fieldErrorsOf(data: unknown): Record<string, string> {
  if (typeof data !== 'object' || data === null || !('error' in data)) return {}
  const error = (data as { error: unknown }).error
  if (typeof error !== 'object' || error === null || !('fields' in error)) return {}
  const fields = (error as { fields: unknown }).fields
  if (typeof fields !== 'object' || fields === null) return {}
  const out: Record<string, string> = {}
  for (const [field, messages] of Object.entries(fields as Record<string, unknown>)) {
    const first = Array.isArray(messages) ? messages[0] : messages
    if (typeof first === 'string') out[field] = first
  }
  return out
}

export function useFieldErrors() {
  const errors = ref<Record<string, string>>({})

  return {
    errors,
    /** The message for a field, or undefined (for PmField's `error`). */
    error: (field: string): string | undefined => errors.value[field],
    /** Any message for this field or one nested under it (a list's items). */
    anyUnder: (prefix: string): string | undefined =>
      errors.value[prefix] ??
      Object.entries(errors.value).find(([key]) => key.startsWith(`${prefix}.`))?.[1],
    set: (data: unknown) => (errors.value = fieldErrorsOf(data)),
    clear: () => (errors.value = {}),
    has: () => Object.keys(errors.value).length > 0,
  }
}
