// The signed-in session as the API layer needs it: the bearer token, the UI language for
// Accept-Language, and what to do when the API answers 401 (P1-01, D8/P2 = A).
//
// The token lives in localStorage (P2 = A): it survives a browser restart, one token per device.
// The main defence against theft is the Content-Security-Policy (C1) and the 30-day lifetime.

const TOKEN_KEY = 'prodmee.token'
// The active company, sent as X-Company by src/api/http.ts only (P1-02, D9).
const COMPANY_KEY = 'prodmee.company'

let unauthorizedHandler: (() => void) | null = null
let companyLostHandler: (() => void) | null = null
let currentLocale = 'en'

function storage(): Storage | null {
  try {
    return globalThis.localStorage ?? null
  } catch {
    return null
  }
}

export function getToken(): string | null {
  return storage()?.getItem(TOKEN_KEY) ?? null
}

export function setToken(token: string): void {
  storage()?.setItem(TOKEN_KEY, token)
}

export function clearToken(): void {
  storage()?.removeItem(TOKEN_KEY)
}

export function setRequestLocale(locale: string): void {
  currentLocale = locale
}

export function getRequestLocale(): string {
  return currentLocale
}

/** Registered by the auth store: called when the API rejects the token. */
export function onUnauthorized(handler: () => void): void {
  unauthorizedHandler = handler
}

export function notifyUnauthorized(): void {
  unauthorizedHandler?.()
}

export function getCompany(): string | null {
  return storage()?.getItem(COMPANY_KEY) ?? null
}

export function setCompany(companyId: string): void {
  storage()?.setItem(COMPANY_KEY, companyId)
}

export function clearCompany(): void {
  storage()?.removeItem(COMPANY_KEY)
}

/** Registered by the company store: called when the API refuses the stored X-Company. */
export function onCompanyLost(handler: () => void): void {
  companyLostHandler = handler
}

export function notifyCompanyLost(): void {
  companyLostHandler?.()
}
