import { describe, expect, it } from 'vitest'
import { h, ref } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmChipsInput from './PmChipsInput.vue'
import PmField from './PmField.vue'

describe('PmChipsInput', () => {
  it('adds, removes and refuses duplicates and over-limit entries', async () => {
    const items = ref<string[]>(['Packaging'])
    const wrapper = mountUi({
      render: () =>
        h(PmField, { label: 'Specialties' }, () =>
          h(PmChipsInput, {
            modelValue: items.value,
            'onUpdate:modelValue': (v: string[]) => (items.value = v),
            max: 3,
            maxLength: 12,
          }),
        ),
    })
    const input = wrapper.get('[data-test="chips-input"]')
    // The label names the input (PmField's id).
    expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'))

    await input.setValue('Co-production')
    await input.trigger('keydown', { key: 'Enter' })
    expect(items.value).toEqual(['Packaging']) // 13 characters: over maxLength

    await input.setValue('  Casting ')
    await input.trigger('keydown', { key: 'Enter' })
    expect(items.value).toEqual(['Packaging', 'Casting'])

    await input.setValue('packaging')
    await wrapper.get('[data-test="chips-add"]').trigger('click')
    expect(items.value).toEqual(['Packaging', 'Casting']) // duplicate, ignoring case

    await input.setValue('Budgets')
    await input.trigger('keydown', { key: 'Enter' })
    expect(items.value).toHaveLength(3)
    expect(input.attributes('disabled')).toBeDefined() // full

    await wrapper.get('[aria-label="Remove Casting"]').trigger('click')
    expect(items.value).toEqual(['Packaging', 'Budgets'])
    await expectNoA11yViolations(document.body)
  })
})
