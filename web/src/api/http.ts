// The custom fetch used by the generated client (Orval `override.mutator`, P1-01 S8). This file
// and src/api/generated/ are the only network code in the web app (ESLint blocks fetch elsewhere).
//
// It adds the bearer token and Accept-Language, and turns any 401 into "signed out".

import { getRequestLocale, getToken, clearToken, notifyUnauthorized } from './session'

export async function apiFetch<T>(url: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  headers.set('Accept-Language', getRequestLocale())

  const token = getToken()
  if (token) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  const response = await fetch(url, { ...options, headers })

  if (response.status === 401 && token) {
    clearToken()
    notifyUnauthorized()
  }

  const text = [204, 205, 304].includes(response.status) ? '' : await response.text()
  const data: unknown = text ? JSON.parse(text) : {}

  return { data, status: response.status, headers: response.headers } as T
}
