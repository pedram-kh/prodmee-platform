import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { h, ref } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmTabs from './PmTabs.vue'

describe('PmTabs', () => {
  it('moves with arrow keys, Home and End, and shows the selected panel', async () => {
    const value = ref('users')
    const wrapper = mountUi({
      render: () =>
        h(
          PmTabs,
          {
            label: 'Settings',
            modelValue: value.value,
            'onUpdate:modelValue': (v: string) => (value.value = v),
            tabs: [
              { value: 'users', label: 'Users' },
              { value: 'keys', label: 'API key' },
              { value: 'usage', label: 'Usage' },
            ],
          },
          { users: () => 'Users panel', keys: () => 'Keys panel', usage: () => 'Usage panel' },
        ),
    })
    await flushPromises()

    const tabs = () => wrapper.findAll('[role="tab"]')
    expect(wrapper.get('[role="tablist"]').attributes('aria-label')).toBe('Settings')
    expect(tabs()[0]?.attributes('aria-selected')).toBe('true')
    expect(wrapper.get('[role="tabpanel"]').text()).toBe('Users panel')

    ;(tabs()[0]?.element as HTMLElement).focus()
    await tabs()[0]?.trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    expect(document.activeElement).toBe(tabs()[1]?.element)

    await tabs()[1]?.trigger('keydown', { key: 'End' })
    await flushPromises()
    expect(document.activeElement).toBe(tabs()[2]?.element)

    await tabs()[2]?.trigger('mousedown', { button: 0 })
    await flushPromises()
    expect(value.value).toBe('usage')
    expect(wrapper.find('[role="tabpanel"][data-state="active"]').text()).toBe('Usage panel')

    await tabs()[2]?.trigger('keydown', { key: 'Home' })
    await flushPromises()
    expect(document.activeElement).toBe(tabs()[0]?.element)
    await expectNoA11yViolations(document.body)
  })
})
