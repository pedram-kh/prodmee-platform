import { computed, type ComputedRef } from 'vue'

import { useCompanyStore } from '@/shared/company/companyStore'

/**
 * The doors this person has (architecture §7, P1-03 D5). Slate comes from an active company
 * membership. Content (writer persona) and Crew (crew persona) are added by phases 4 and 7.
 */
export type Door = 'slate' | 'content' | 'crew'

export function useDoors(): ComputedRef<Door[]> {
  const company = useCompanyStore()
  return computed<Door[]>(() => (company.companies.length > 0 ? ['slate'] : []))
}
