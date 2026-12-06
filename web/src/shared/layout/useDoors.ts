import { computed, type ComputedRef } from 'vue'
import { useRoute } from 'vue-router'

import { writerOf } from '@/doors/content/writer'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'

/**
 * The doors this person has (architecture §7, P1-03 D5). Slate comes from an active company
 * membership; Content from the writer persona (P4). Crew (crew persona) is added by phase 7.
 */
export type Door = 'slate' | 'content' | 'crew'

export function useDoors(): ComputedRef<Door[]> {
  const company = useCompanyStore()
  const auth = useAuthStore()
  return computed<Door[]>(() => [
    ...(company.companies.length > 0 ? (['slate'] as const) : []),
    ...(writerOf(auth.user) ? (['content'] as const) : []),
  ])
}

/** P4: the door the current page belongs to (its route's `meta.door`; the Slate's by default). */
export function useCurrentDoor(): ComputedRef<Door> {
  const route = useRoute()
  return computed<Door>(() => route.meta.door ?? 'slate')
}

/** Where each door opens. */
export const DOOR_HOME: Record<Door, string> = { slate: '/', content: '/write', crew: '/' }
