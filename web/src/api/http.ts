// The custom fetch used by the generated client (Orval `override.mutator`, P1-01 S8). This file
// and src/api/generated/ are the only network code in the web app (ESLint blocks fetch elsewhere).
//
// It adds the bearer token, Accept-Language and the active company (X-Company, P1-02 D9). It turns
// any 401 into "signed out", and a 403 company_access_denied into "pick another company".
//
// P2-02 half 2 walk: it never rejects. A request that never got an answer (offline, or cancelled
// because the page was left) is status 0, and a body that is not JSON is an empty one; every caller
// already treats a status it does not expect as a failure, so nothing is left unhandled in a
// component (the "Unhandled error during execution of mounted hook" warnings).

import {
  clearCompany,
  clearToken,
  getCompany,
  getRequestLocale,
  getToken,
  notifyCompanyLost,
  notifyUnauthorized,
} from './session'
import { errorCode } from './errors'

export async function apiFetch<T>(url: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  headers.set('Accept-Language', getRequestLocale())

  const token = getToken()
  if (token) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  // A request may name its own company (P1-07: leaving a company other than the active one);
  // otherwise it is the active company.
  const explicitCompany = headers.has('X-Company')
  const company = getCompany()
  if (company && !explicitCompany) {
    headers.set('X-Company', company)
  }

  let response: Response
  try {
    response = await fetch(url, { ...options, headers })
  } catch {
    return { data: {}, status: 0, headers: new Headers() } as T
  }

  if (response.status === 401 && token) {
    clearToken()
    notifyUnauthorized()
  }

  const data = [204, 205, 304].includes(response.status) ? {} : await body(response)

  if (
    response.status === 403 &&
    company &&
    !explicitCompany &&
    errorCode(data) === 'company_access_denied'
  ) {
    clearCompany()
    notifyCompanyLost()
  }

  return { data, status: response.status, headers: response.headers } as T
}

/** The JSON body, or {} when it cannot be read or is not JSON (a proxy's error page, a cut-off reply). */
async function body(response: Response): Promise<unknown> {
  try {
    const text = await response.text()
    return text ? (JSON.parse(text) as unknown) : {}
  } catch {
    return {}
  }
}
