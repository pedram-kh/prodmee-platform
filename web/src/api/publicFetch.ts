// The public share and showcase pages' own fetch (P2-04, C3). Not apiFetch: it never sends the
// person's token or X-Company, even in a signed-in browser, and a 401 or 403 here never signs
// anyone out. Like apiFetch it never rejects: no answer is status 0, an unreadable body is {}.

import {
  getV1PublicDocumentsUrlUrl,
  getV1PublicShareShowUrl,
  getV1PublicShowcaseProjectUrl,
  getV1PublicShowcaseShowUrl,
  type PublicProjectResource,
  type PublicShowcaseResource,
} from './generated/prodmee'
import { getRequestLocale } from './session'

export interface PublicAnswer<T> {
  status: number
  data: T | null
}

/** The only headers a public request carries. */
export function publicHeaders(): Headers {
  const headers = new Headers()
  headers.set('Accept', 'application/json')
  headers.set('Accept-Language', getRequestLocale())
  return headers
}

async function publicFetch<T>(url: string, init: RequestInit = {}): Promise<PublicAnswer<T>> {
  const headers = publicHeaders()
  if (init.body) headers.set('Content-Type', 'application/json')
  let response: Response
  try {
    response = await fetch(url, { ...init, headers, credentials: 'omit' })
  } catch {
    return { status: 0, data: null }
  }
  try {
    const text = await response.text()
    const body = text ? (JSON.parse(text) as { data?: T }) : null
    return { status: response.status, data: body?.data ?? null }
  } catch {
    return { status: response.ok ? 0 : response.status, data: null }
  }
}

/** A shared project's page (404 link_unavailable for every unavailable case, D-A4). */
export function publicShare(token: string): Promise<PublicAnswer<PublicProjectResource>> {
  return publicFetch(getV1PublicShareShowUrl(token))
}

/** A showcase: its title, note, the company and its projects as cards. */
export function publicShowcase(token: string): Promise<PublicAnswer<PublicShowcaseResource>> {
  return publicFetch(getV1PublicShowcaseShowUrl(token))
}

/** One project of a showcase. */
export function publicShowcaseProject(
  token: string,
  projectId: string,
): Promise<PublicAnswer<PublicProjectResource>> {
  return publicFetch(getV1PublicShowcaseProjectUrl(token, projectId))
}

/** A 60-second URL to open or download one shared document of a share link or a showcase. */
export function publicDocumentUrl(
  kind: 'share' | 'showcase',
  token: string,
  documentId: string,
  download: boolean,
): Promise<PublicAnswer<{ url: string; expiresAt: string }>> {
  return publicFetch(getV1PublicDocumentsUrlUrl(kind, token, documentId), {
    method: 'POST',
    body: JSON.stringify({ download }),
  })
}
