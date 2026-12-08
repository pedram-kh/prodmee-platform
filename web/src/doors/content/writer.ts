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
  // CH-012 (H2b): while `content.enabled` is off the Content door does not exist; the persona stays
  // as data on the server and comes back when the flag is on.
  return contentOn(user) ? (user?.writer ?? null) : null
}

/** CH-012: the writer's side of the marketplace exists for this person (`content.enabled` on). */
export function contentOn(user: UserResource | null | undefined): boolean {
  return user?.contentEnabled === true
}

/** CH-012: the person has the writer persona, whether or not the Content door is open. */
export function hasWriterPersona(user: UserResource | null | undefined): boolean {
  return (user?.writer ?? null) !== null
}
