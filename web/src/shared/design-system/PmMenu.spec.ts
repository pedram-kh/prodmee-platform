import { describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { h } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmMenu from './PmMenu.vue'

function items(): HTMLElement[] {
  return [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')]
}

describe('PmMenu', () => {
  it('opens from the keyboard, arrow keys move, Enter selects, Escape closes', async () => {
    const chosen: string[] = []
    const wrapper = mountUi({
      render: () =>
        h(
          PmMenu,
          {
            heading: 'ana@example.test',
            items: [
              { key: 'en', label: 'English', current: true },
              { key: 'es', label: 'Español' },
              { key: 'signout', label: 'Sign out', separatorBefore: true },
            ],
            onSelect: (key: string) => chosen.push(key),
          },
          { trigger: () => h('button', { id: 'trigger' }, 'Account') },
        ),
    })
    const trigger = wrapper.get('#trigger')
    expect(trigger.attributes('aria-haspopup')).toBe('menu')
    expect(trigger.attributes('aria-expanded')).toBe('false')

    ;(trigger.element as HTMLElement).focus()
    await trigger.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(trigger.attributes('aria-expanded')).toBe('true')
    expect(document.querySelector('[role="menu"]')).not.toBeNull()
    expect(items().map((i) => i.textContent?.trim())).toEqual(['English', 'Español', 'Sign out'])
    expect(document.activeElement).toBe(items()[0])
    await expectNoA11yViolations(document.body)

    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }),
    )
    await flushPromises()
    expect(document.activeElement).toBe(items()[1])

    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
    )
    await flushPromises()
    expect(chosen).toEqual(['es'])
    expect(document.querySelector('[role="menu"]')).toBeNull()

    await trigger.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    document.activeElement?.dispatchEvent(
      new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
    )
    await flushPromises()
    expect(document.querySelector('[role="menu"]')).toBeNull()
    // Reka returns focus to the trigger on the next tick after closing.
    await vi.waitFor(() => expect(document.activeElement).toBe(trigger.element))
  })
})
