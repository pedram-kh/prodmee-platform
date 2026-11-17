import { describe, expect, it } from 'vitest'
import { h, reactive } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmField from '@/shared/design-system/PmField.vue'
import PmInput from '@/shared/design-system/PmInput.vue'
import { useSuggestions } from './useSuggestions'

// P2-03 re-walk fix X1: a value Sícala suggested is marked until the person edits it or saves.
describe('useSuggestions', () => {
  it('marks a suggested value, and clears it when the field is edited or on save', () => {
    const form = reactive({ tagline: '', packaging: '' })
    const s = useSuggestions(form)

    form.tagline = 'One night.'
    s.mark('tagline', 'One night.')
    form.packaging = 'Beta Studio.'
    s.mark('packaging', 'Beta Studio.')
    expect([s.is('tagline'), s.is('packaging')]).toEqual([true, true])

    form.tagline = 'One night in Madrid.'
    expect(s.is('tagline')).toBe(false)
    expect(s.is('packaging')).toBe(true)

    s.clear()
    expect(s.is('packaging')).toBe(false)
  })
})

describe('PmField suggested', () => {
  it('shows the tag, describes the control with it, and marks the field (not by colour alone)', async () => {
    const wrapper = mountUi({
      render: () =>
        h(PmField, { label: 'Tagline', suggested: 'Suggested by Sícala' }, () => h(PmInput)),
    })
    const input = wrapper.get('input')
    const tag = wrapper.get('[data-test="field-suggested"]')
    expect(tag.text()).toBe('Suggested by Sícala')
    expect(input.attributes('aria-describedby')).toBe(tag.attributes('id'))
    expect(wrapper.get('.pm-field').classes()).toContain('pm-field--suggested')
    await expectNoA11yViolations(document.body)

    const plain = mountUi({ render: () => h(PmField, { label: 'Logline' }, () => h(PmInput)) })
    expect(plain.find('[data-test="field-suggested"]').exists()).toBe(false)
    expect(plain.get('.pm-field').classes()).not.toContain('pm-field--suggested')
  })
})
