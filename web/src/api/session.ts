// The signed-in session as the API layer needs it: the bearer token, the UI language for
// Accept-Language, and what to do when the API answers 401 (P1-01, D8/P2 = A).
//
// The token lives in localStorage (P2 = A): it survives a browser restart, one token per device.
// The main defence against theft is the Content-Security-Policy (C1) and the 30-day lifetime.

const TOKEN_KEY = 'prodmee.token'

let unauthorizedHandler: (() => void) | null = null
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
