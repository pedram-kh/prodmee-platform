// The custom fetch used by the generated client (Orval `override.mutator`, P1-01 S8). This file
// and src/api/generated/ are the only network code in the web app (ESLint blocks fetch elsewhere).
//
// It adds the bearer token, Accept-Language and the active company (X-Company, P1-02 D9). It turns
// any 401 into "signed out", and a 403 company_access_denied into "pick another company".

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

  const response = await fetch(url, { ...options, headers })

  if (response.status === 401 && token) {
    clearToken()
    notifyUnauthorized()
  }

  const text = [204, 205, 304].includes(response.status) ? '' : await response.text()
  const data: unknown = text ? JSON.parse(text) : {}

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
