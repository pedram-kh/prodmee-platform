import { afterEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmNotice from './PmNotice.vue'
import PmToaster from './PmToaster.vue'
import { TOAST_MS, toastState, useToast } from './toast'

afterEach(() => {
  toastState.toasts = []
  vi.useRealTimers()
})

describe('PmToast', () => {
  it('announces in a polite live region and dismisses', async () => {
    vi.useFakeTimers()
    const wrapper = mountUi(PmToaster)
    const { show } = useToast()

    show('Invitation sent to lucia@example.test.')
    show('Something went wrong.', 'error')
    await nextTick()

    expect(wrapper.get('[aria-live="polite"]').text()).toContain(
      'Invitation sent to lucia@example.test.',
    )
    expect(wrapper.findAll('[data-test="toast"]')).toHaveLength(2)
    vi.useRealTimers()
    await expectNoA11yViolations(document.body)
    vi.useFakeTimers()
    // Timers scheduled before the switch belong to the real clock; reschedule on the fake one.
    await wrapper.get('[role="region"]').trigger('pointerenter', { pointerType: 'mouse' })
    await wrapper.get('[role="region"]').trigger('pointerleave', { pointerType: 'mouse' })

    await wrapper.findAll('button')[0]?.trigger('click')
    expect(toastState.toasts.map((t) => t.message)).toEqual(['Something went wrong.'])

    vi.advanceTimersByTime(TOAST_MS + 10)
    expect(toastState.toasts).toEqual([])
  })

  it('pauses while a mouse hovers', async () => {
    vi.useFakeTimers()
    const wrapper = mountUi(PmToaster)
    useToast().show('Saved')
    await nextTick()
    await wrapper.get('[role="region"]').trigger('pointerenter', { pointerType: 'mouse' })
    vi.advanceTimersByTime(TOAST_MS * 2)
    expect(toastState.toasts).toHaveLength(1)
    await wrapper.get('[role="region"]').trigger('pointerleave', { pointerType: 'mouse' })
    vi.advanceTimersByTime(TOAST_MS + 10)
    expect(toastState.toasts).toHaveLength(0)
  })

  // P2-03 walk fix W3: a tap fires pointerenter and never a matching leave; it must not hold a
  // toast up (on a phone the stack covered Sícala's composer).
  it('never pauses for a touch or a pen', async () => {
    vi.useFakeTimers()
    const wrapper = mountUi(PmToaster)
    useToast().show('Saved')
    await nextTick()
    await wrapper.get('[role="region"]').trigger('pointerenter', { pointerType: 'touch' })
    await wrapper.get('[role="region"]').trigger('pointerenter', { pointerType: 'pen' })
    vi.advanceTimersByTime(TOAST_MS + 10)
    expect(toastState.toasts).toHaveLength(0)
  })
})

describe('PmNotice', () => {
  it('uses status or alert by tone', async () => {
    const info = mountUi(PmNotice, { props: { tone: 'info' }, slots: { default: 'Heads up' } })
    const error = mountUi(PmNotice, { props: { tone: 'error' }, slots: { default: 'Failed' } })
    const warn = mountUi(PmNotice, { props: { tone: 'warn' }, slots: { default: 'Careful' } })
    expect(info.attributes('role')).toBe('status')
    expect(error.attributes('role')).toBe('alert')
    expect(warn.attributes('role')).toBe('alert')
    await expectNoA11yViolations(document.body)
  })
})
