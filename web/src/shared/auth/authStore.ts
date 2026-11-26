import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import {
  v1AuthLogin,
  v1AuthLoginCode,
  v1AuthLogout,
  v1MeShow,
  v1MeUpdate,
  type UpdateMeRequest,
  type UserResource,
} from '@/api/generated/prodmee'
import { clearToken, getToken, onUnauthorized, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'

/** What a sign-in step can report to the page; the page turns it into translated text. */
export type AuthError = 'invalidCode' | 'invalidEmail' | 'rateLimited' | 'generic'

export class AuthStepError extends Error {
  constructor(public readonly kind: AuthError) {
    super(kind)
  }
}

function errorFor(status: number): AuthError {
  if (status === 429) return 'rateLimited'
  if (status === 422) return 'invalidCode'
  return 'generic'
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<UserResource | null>(null)
  const token = ref<string | null>(getToken())
  const isSignedIn = computed(() => token.value !== null)

  /**
   * Every way a session ends comes here: Sign out, a 401 on any request (expired or revoked token,
   * signed out on another device, user disabled) and a token that no longer loads. The next person
   * on this browser starts without the previous one's company (P1-02): the stored choice and, since
   * the router's guard loads the company list once (P2-03), the company store as well.
   */
  function forget(): void {
    clearToken()
    useCompanyStore().reset()
    token.value = null
    user.value = null
  }

  // Any 401 from the API means the token is gone (expired, revoked, user disabled).
  onUnauthorized(forget)

  /** Step 1: ask for a code. The API answers the same way for every email (P1-01, D4). */
  async function requestCode(email: string): Promise<void> {
    const response = await v1AuthLoginCode({ email })
    if (response.status === 202) return
    if (response.status === 422) throw new AuthStepError('invalidEmail')
    throw new AuthStepError(errorFor(response.status))
  }

  /** Step 2: exchange the code for a token. */
  async function login(email: string, code: string): Promise<UserResource> {
    const response = await v1AuthLogin({ email, code })
    if (response.status !== 200) throw new AuthStepError(errorFor(response.status))

    setToken(response.data.data.token)
    token.value = response.data.data.token
    user.value = response.data.data.user
    return response.data.data.user
  }

  /**
   * Loads the user for a stored token (after a reload). Returns null when signed out, or when the
   * check got no answer. Only a 401 (the API refused the token) forgets the token. Status 0 (the
   * request was aborted, a page left while it was in flight, or the network dropped) and a 5xx
   * keep it: the person is still signed in and the next navigation checks again (CH-002, TD-074).
   */
  async function loadMe(): Promise<UserResource | null> {
    if (!token.value) return null
    if (user.value) return user.value
    const response = await v1MeShow()
    if (response.status === 401) {
      forget()
      return null
    }
    if (response.status !== 200) return null
    user.value = response.data.data
    return user.value
  }

  async function updateMe(changes: UpdateMeRequest): Promise<void> {
    const response = await v1MeUpdate(changes)
    if (response.status !== 200) throw new AuthStepError(errorFor(response.status))
    user.value = response.data.data
  }

  async function logout(): Promise<void> {
    try {
      await v1AuthLogout()
    } finally {
      forget()
    }
  }

  return { user, token, isSignedIn, requestCode, login, loadMe, updateMe, logout, forget }
})
