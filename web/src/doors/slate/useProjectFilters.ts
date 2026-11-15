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
}

const KEYS = ['q', 'format', 'genre', 'origin', 'budget', 'stage', 'archived'] as const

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
  }))

  const active = computed(() => KEYS.some((k) => Boolean(filters.value[k])))

  function set(patch: Partial<ProjectFilters>): void {
    const next: Record<string, string> = {}
    const merged = { ...filters.value, ...patch }
    for (const key of KEYS) {
      const value = merged[key]
      if (key === 'archived') {
        if (value) next[key] = '1'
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
  const params: Record<string, string> = {}
  if (f.q.trim()) params['filter[q]'] = f.q.trim()
  if (f.format) params['filter[format]'] = f.format
  if (f.genre) params['filter[genre]'] = f.genre
  if (f.origin) params['filter[origin]'] = f.origin
  if (f.budget) params['filter[budgetTier]'] = f.budget
  if (f.stage) params['filter[stage]'] = f.stage
  if (f.archived) params['filter[archived]'] = 'only'
  return params as V1ProjectsIndexParams
}
