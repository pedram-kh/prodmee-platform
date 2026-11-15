import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'

import {
  v1AdminSecondFactorConfirm,
  v1AdminSecondFactorEnrol,
  v1AdminSecondFactorShow,
  v1AdminSecondFactorVerify,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'

/*
 * The platform admin's second factor in the browser (P1-07, D5). The API binds a pass to this
 * device's token (12 hours); sensitive actions need one from the last 15 minutes, and answer
 * `second_factor_stale` otherwise. `act()` runs such an action: on that answer it opens the code
 * prompt, and retries once the code is accepted. Nothing secret is kept here: the secret and the
 * recovery codes are shown once by the setup screen and never stored.
 */
export interface SecondFactorStatus {
  enrolled: boolean
  enrolmentOpen: boolean
  verifiedUntil: string | null
  lockedUntil: string | null
}

interface ApiResult {
  status: number
  data: unknown
}

export const useAdminStore = defineStore('admin', () => {
  const status = ref<SecondFactorStatus | null>(null)
  /** 'unknown' until loaded; 'none' when the area does not exist for this person (404). */
  const access = ref<'unknown' | 'admin' | 'none'>('unknown')
  const prompt = ref<{ resolve: (passed: boolean) => void } | null>(null)

  async function load(): Promise<void> {
    const response = await v1AdminSecondFactorShow()
    if (response.status === 200) {
      status.value = response.data.data
      access.value = 'admin'
    } else {
      status.value = null
      access.value = 'none'
    }
  }

  const passed = () =>
    status.value?.verifiedUntil != null && new Date(status.value.verifiedUntil) > new Date()

  /**
   * The console is open on this device: a platform admin, enrolled, with a pass (TD-052). Pages
   * load when this becomes true (useAdminReady), so nothing is requested while the gate still asks
   * for the code, and everything is requested again once the code is accepted.
   */
  const open = computed(
    () => access.value === 'admin' && status.value?.enrolled === true && passed(),
  )

  /**
   * Runs a console read (TD-052, second form). A read refused with `second_factor_required` means
   * this device's pass has ended (12 hours, or the server forgot it): the device is marked not
   * passed, so the gate asks for the code again, and the page reloads once it is accepted.
   */
  async function read<T extends ApiResult>(run: () => Promise<T>): Promise<T> {
    const result = await run()
    if (
      result.status === 403 &&
      errorCode(result.data) === 'second_factor_required' &&
      status.value !== null
    ) {
      status.value = { ...status.value, verifiedUntil: null }
    }
    return result
  }

  /** Verifies this device with an app code or a recovery code; returns the error code, or null. */
  async function verify(code: string, recovery = false): Promise<string | null> {
    const response = await v1AdminSecondFactorVerify(
      recovery ? { recoveryCode: code.trim() } : { code: code.trim() },
    )
    if (response.status === 200) {
      status.value = response.data.data
      return null
    }
    return errorCode(response.data) ?? 'second_factor_invalid'
  }

  async function enrol(): Promise<{ secret: string; uri: string } | string> {
    const response = await v1AdminSecondFactorEnrol()
    return response.status === 200
      ? response.data.data
      : (errorCode(response.data) ?? 'enrolment_closed')
  }

  /** Confirms enrolment; the recovery codes, this once, or the error code. */
  async function confirm(code: string): Promise<string[] | string> {
    const response = await v1AdminSecondFactorConfirm({ code: code.trim() })
    if (response.status !== 200) return errorCode(response.data) ?? 'second_factor_invalid'
    await load()
    return response.data.data.recoveryCodes
  }

  /** Opens the code prompt; resolves true once a code was accepted, false if it was closed. */
  function askForCode(): Promise<boolean> {
    return new Promise((resolve) => {
      prompt.value = { resolve }
    })
  }

  function settlePrompt(passedNow: boolean): void {
    prompt.value?.resolve(passedNow)
    prompt.value = null
  }

  /**
   * Runs a sensitive action; asks for a fresh code when the API says so, then runs it again.
   * Returns the last result (the caller reads its status and error).
   */
  async function act<T extends ApiResult>(run: () => Promise<T>): Promise<T> {
    const first = await run()
    const code = errorCode(first.data)
    if (
      first.status !== 403 ||
      (code !== 'second_factor_stale' && code !== 'second_factor_required')
    )
      return first
    if (!(await askForCode())) return first
    return run()
  }

  function reset(): void {
    status.value = null
    access.value = 'unknown'
    prompt.value = null
  }

  return {
    status,
    access,
    prompt,
    open,
    read,
    load,
    passed,
    verify,
    enrol,
    confirm,
    askForCode,
    settlePrompt,
    act,
    reset,
  }
})

/**
 * Loads a console page's data whenever the console opens on this device (TD-052): at once if it is
 * already open, after the code is accepted, and again after a pass that ended is renewed. The one
 * mechanism every console page uses instead of loading in onMounted.
 */
export function useAdminReady(load: () => unknown): void {
  const admin = useAdminStore()
  watch(
    () => admin.open,
    (isOpen) => {
      if (isOpen) void load()
    },
    { immediate: true },
  )
}
