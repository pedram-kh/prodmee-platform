import { computed } from 'vue'
import { useRoute, useRouter, type LocationQuery } from 'vue-router'

import type { V1ProjectsIndexParams } from '@/api/generated/prodmee'

/** The filters of the board and the list (P2-01, D6), kept in the address (shareable, reloadable). */
export interface ProjectFilters {
  q: string
  format: string
  genre: string
  origin: string
  budget: string
  stage: string
  archived: boolean
  /**
   * CH-009 F11c: the production type (proprietary, coproduction, service). It replaced the
   * co-production filter: an old address with `coprod=yes|no` is read as coproduction|proprietary.
   */
  prodType: string
  /** P2-02 (D12): user ids; a project must have every one of them (AND). In the address as `people=a,b`. */
  people: string[]
  /** CH-008 (G4): a group's id: the projects that group is on. */
  group: string
}

const KEYS = [
  'q',
  'format',
  'genre',
  'origin',
  'budget',
  'stage',
  'archived',
  'prodType',
  'people',
  'group',
] as const

function text(query: LocationQuery, key: string): string {
  const value = query[key]
  return typeof value === 'string' ? value : ''
}

export function useProjectFilters() {
  const route = useRoute()
  const router = useRouter()

  const filters = computed<ProjectFilters>(() => ({
    q: text(route.query, 'q'),
    format: text(route.query, 'format'),
    genre: text(route.query, 'genre'),
    origin: text(route.query, 'origin'),
    budget: text(route.query, 'budget'),
    stage: text(route.query, 'stage'),
    archived: text(route.query, 'archived') === '1',
    prodType:
      text(route.query, 'prodType') ||
      ({ yes: 'coproduction', no: 'proprietary' } as Record<string, string>)[
        text(route.query, 'coprod')
      ] ||
      '',
    people: text(route.query, 'people').split(',').filter(Boolean),
    group: text(route.query, 'group'),
  }))

  const active = computed(() =>
    KEYS.some((k) => {
      const value = filters.value[k]
      return Array.isArray(value) ? value.length > 0 : Boolean(value)
    }),
  )

  function set(patch: Partial<ProjectFilters>): void {
    const next: Record<string, string> = {}
    const merged = { ...filters.value, ...patch }
    for (const key of KEYS) {
      const value = merged[key]
      if (key === 'archived') {
        if (value) next[key] = '1'
      } else if (Array.isArray(value)) {
        if (value.length) next[key] = value.join(',')
      } else if (typeof value === 'string' && value !== '') {
        next[key] = value
      }
    }
    void router.replace({ query: next })
  }

  function clear(): void {
    void router.replace({ query: {} })
  }

  return { filters, active, set, clear }
}

/** The list request's parameters for a set of filters. */
export function filterParams(f: ProjectFilters): V1ProjectsIndexParams {
  const params: Record<string, string | string[]> = {}
  if (f.q.trim()) params['filter[q]'] = f.q.trim()
  if (f.format) params['filter[format]'] = f.format
  if (f.genre) params['filter[genre]'] = f.genre
  if (f.origin) params['filter[origin]'] = f.origin
  if (f.budget) params['filter[budgetTier]'] = f.budget
  if (f.stage) params['filter[stage]'] = f.stage
  if (f.archived) params['filter[archived]'] = 'only'
  if (f.prodType) params['filter[prodType]'] = f.prodType
  if (f.people.length) params['filter[people][]'] = f.people
  if (f.group) params['filter[group]'] = f.group
  return params as V1ProjectsIndexParams
}
