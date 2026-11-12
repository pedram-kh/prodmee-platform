import { describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h, ref } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmButton from './PmButton.vue'
import PmConfirm from './PmConfirm.vue'
import PmDialog from './PmDialog.vue'
import { useConfirm } from './confirm'

const open = ref(false)
const Harness = defineComponent({
  setup: () => () =>
    h('div', [
      h('button', { id: 'opener', onClick: () => (open.value = true) }, 'Open'),
      h(
        PmDialog,
        {
          open: open.value,
          'onUpdate:open': (v: boolean) => (open.value = v),
          title: 'Invite someone',
        },
        {
          default: () => h('input', { id: 'first', 'aria-label': 'Email' }),
          footer: () => h(PmButton, { id: 'last' }, () => 'Send'),
        },
      ),
    ]),
})

function dialog(): HTMLElement | null {
  return document.querySelector('[role="dialog"]')
}

describe('PmDialog', () => {
  it('traps focus, closes on Escape and on the scrim, and returns focus to the opener', async () => {
    open.value = false
    const wrapper = mountUi(Harness)
    const opener = wrapper.get('#opener')
    ;(opener.element as HTMLElement).focus()
    await opener.trigger('click')
    await flushPromises()

    expect(dialog()).not.toBeNull()
    expect(dialog()?.getAttribute('aria-labelledby')).toBeTruthy()
    expect(
      document.getElementById(dialog()?.getAttribute('aria-labelledby') ?? '')?.textContent,
    ).toBe('Invite someone')
    // Focus moved into the dialog.
    expect(dialog()?.contains(document.activeElement)).toBe(true)
    await expectNoA11yViolations(document.body)

    // Focus moved outside while the dialog is open comes back inside (the trap; BR4).
    ;(opener.element as HTMLElement).focus()
    await vi.waitFor(() => expect(dialog()?.contains(document.activeElement)).toBe(true))

    // Tab from the last focusable element wraps to the first: focus never leaves the dialog.
    const last = document.getElementById('last') as HTMLElement
    last.focus()
    last.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true }))
    await flushPromises()
    expect(dialog()?.contains(document.activeElement)).toBe(true)

    // Escape closes and focus returns to the opener.
    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
    )
    await flushPromises()
    expect(open.value).toBe(false)
    expect(dialog()).toBeNull()
    expect(document.activeElement).toBe(opener.element)

    // The scrim closes too.
    open.value = true
    await flushPromises()
    const outside = document.body
    outside.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))
    await flushPromises()
    expect(open.value).toBe(false)
  })
})

describe('PmConfirm', () => {
  it('resolves true on confirm and false on cancel or Escape', async () => {
    mountUi(PmConfirm)
    const ask = useConfirm()
    const request = {
      title: 'Disable Ben?',
      message: 'Ben will lose access.',
      confirmLabel: 'Disable',
      danger: true,
    }

    const first = ask(request)
    await flushPromises()
    expect(dialog()?.textContent).toContain('Ben will lose access.')
    // F4: the safe choice has the initial focus, not the close button.
    expect(document.activeElement?.getAttribute('data-test')).toBe('confirm-cancel')
    ;(document.querySelector('[data-test="confirm-ok"]') as HTMLElement).click()
    expect(await first).toBe(true)

    const second = ask(request)
    await flushPromises()
    ;(document.querySelector('[data-test="confirm-cancel"]') as HTMLElement).click()
    expect(await second).toBe(false)

    const third = ask(request)
    await flushPromises()
    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
    )
    expect(await third).toBe(false)
    await flushPromises()
    expect(dialog()).toBeNull()
  })
})
