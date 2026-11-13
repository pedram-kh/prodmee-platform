import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { h } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmPopover from './PmPopover.vue'

function popover(): HTMLElement | null {
  return document.querySelector('[data-test="popover"]')
}

describe('PmPopover', () => {
  it('opens from its trigger, traps nothing, closes on Escape and outside click, returns focus', async () => {
    const wrapper = mountUi({
      render: () =>
        h('div', [
          h(
            PmPopover,
            { label: 'Profile of Ana' },
            {
              trigger: () => h('button', { id: 'trigger' }, 'Ana'),
              default: () => h('a', { href: '/x', id: 'inside' }, 'View profile'),
            },
          ),
          h('button', { id: 'outside' }, 'Elsewhere'),
        ]),
    })
    const trigger = wrapper.get('#trigger')
    expect(trigger.attributes('aria-expanded')).toBe('false')

    await trigger.trigger('click')
    await flushPromises()
    expect(popover()).not.toBeNull()
    expect(popover()?.getAttribute('role')).toBe('dialog')
    expect(popover()?.getAttribute('aria-label')).toBe('Profile of Ana')
    await expectNoA11yViolations(document.body)

    // Not modal: focus may leave it (nothing is trapped), and moving focus outside closes it.
    ;(document.getElementById('outside') as HTMLElement).focus()
    await flushPromises()
    expect(document.activeElement?.id).toBe('outside')
    expect(popover()).toBeNull()

    // Escape closes and focus returns to the trigger.
    await trigger.trigger('click')
    await flushPromises()
    expect(popover()).not.toBeNull()
    popover()?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(popover()).toBeNull()
    expect(document.activeElement?.id).toBe('trigger')

    // The close button closes it too.
    await trigger.trigger('click')
    await flushPromises()
    ;(document.querySelector('[aria-label="Close"]') as HTMLElement).click()
    await flushPromises()
    expect(popover()).toBeNull()
  })
})
