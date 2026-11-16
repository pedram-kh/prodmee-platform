// The custom fetch used by the generated client (Orval `override.mutator`, P1-01 S8). This file
// and src/api/generated/ are the only network code in the web app (ESLint blocks fetch elsewhere).
//
// It adds the bearer token, Accept-Language and the active company (X-Company, P1-02 D9). It turns
// any 401 into "signed out", and a 403 company_access_denied into "pick another company".
//
// P2-02 half 2 walk: it never rejects. A request that never got an answer (offline, or cancelled
// because the page was left) is status 0; every caller already treats a status it does not expect
// as a failure, so nothing is left unhandled in a component (the "Unhandled error during execution
// of mounted hook" warnings). Review R5: a 2xx whose body cannot be read, is empty or is not JSON
// is a failure too (status 0), never a success with nothing in it; 204, 205 and 304 carry no body.
// Any other status keeps its code with an empty body (a proxy's error page).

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

  const noBody = [204, 205, 304].includes(response.status)
  const read = noBody ? {} : await body(response)
  const ok = response.status >= 200 && response.status < 300
  if (read === UNREADABLE && ok) {
    return { data: {}, status: 0, headers: response.headers } as T
  }
  const data = read === UNREADABLE ? {} : read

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

const UNREADABLE = Symbol('unreadable')

/** The JSON body, or UNREADABLE when it cannot be read, is empty or is not JSON (a cut-off reply). */
async function body(response: Response): Promise<unknown> {
  try {
    const text = await response.text()
    return text ? (JSON.parse(text) as unknown) : UNREADABLE
  } catch {
    return UNREADABLE
  }
}
