import type { UserResource } from '@/api/generated/prodmee'

/*
 * P4: the writer persona as `GET /me` gives it (`null` without one). Kept apart from content.ts
 * (no runtime import of the generated client), so the router and the shell can use it.
 */
export interface WriterSummary {
  id: string
  penName: string
  status: 'active' | 'paused'
}

/**
 * The person's writer persona, or null. Read defensively: the generated client types the field as
 * a string (the API's spec), while the API sends an object or null.
 */
export function writerOf(user: UserResource | null | undefined): WriterSummary | null {
  return user?.writer ?? null
}
