import { inject, type InjectionKey, type Ref } from 'vue'

/** What PmField gives its control: the ids that tie label, hint and error to it. */
export interface FieldContext {
  id: string
  describedBy: Ref<string | undefined>
  invalid: Ref<boolean>
  required: Ref<boolean>
}

export const fieldKey: InjectionKey<FieldContext> = Symbol('pm-field')

/** For controls: the surrounding field's ids, or nothing when used on their own. */
export function useField(): FieldContext | undefined {
  return inject(fieldKey, undefined)
}
