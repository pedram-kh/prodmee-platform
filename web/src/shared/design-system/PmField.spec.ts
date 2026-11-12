import { describe, expect, it } from 'vitest'
import { h, ref } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmCheckbox from './PmCheckbox.vue'
import PmField from './PmField.vue'
import PmInput from './PmInput.vue'
import PmSelect from './PmSelect.vue'
import PmTextarea from './PmTextarea.vue'

describe('PmField', () => {
  it('connects label, hint and error to the control', async () => {
    const wrapper = mountUi({
      render: () =>
        h(PmField, { label: 'Email', hint: 'Work email', error: 'Not valid', required: true }, () =>
          h(PmInput, { type: 'email' }),
        ),
    })
    const input = wrapper.get('input')
    const label = wrapper.get('label')
    expect(label.attributes('for')).toBe(input.attributes('id'))
    const describedBy = (input.attributes('aria-describedby') ?? '').split(' ')
    expect(describedBy).toHaveLength(2)
    expect(describedBy.map((id) => document.getElementById(id)?.textContent)).toEqual([
      'Work email',
      'Not valid',
    ])
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('required')).toBeDefined()
    await expectNoA11yViolations(document.body)
  })

  it('has no invalid state or description without hint and error', () => {
    const wrapper = mountUi({ render: () => h(PmField, { label: 'Name' }, () => h(PmInput)) })
    expect(wrapper.get('input').attributes('aria-invalid')).toBeUndefined()
    expect(wrapper.get('input').attributes('aria-describedby')).toBeUndefined()
  })
})

describe('PmInput, PmTextarea, PmSelect and PmCheckbox', () => {
  it('emit v-model updates', async () => {
    const text = ref('')
    const bio = ref('')
    const role = ref('member')
    const agree = ref(false)
    const wrapper = mountUi({
      render: () =>
        h('div', [
          h(PmField, { label: 'Name' }, () =>
            h(PmInput, {
              modelValue: text.value,
              'onUpdate:modelValue': (v: string) => (text.value = v),
            }),
          ),
          h(PmField, { label: 'Bio' }, () =>
            h(PmTextarea, {
              modelValue: bio.value,
              'onUpdate:modelValue': (v: string) => (bio.value = v),
            }),
          ),
          h(PmField, { label: 'Role' }, () =>
            h(PmSelect, {
              modelValue: role.value,
              'onUpdate:modelValue': (v: string) => (role.value = v),
              options: [
                { value: 'member', label: 'Member' },
                { value: 'admin', label: 'Admin' },
              ],
            }),
          ),
          h(PmCheckbox, {
            label: 'Agree',
            modelValue: agree.value,
            'onUpdate:modelValue': (v: boolean) => (agree.value = v),
          }),
        ]),
    })

    await wrapper.get('input[type="text"]').setValue('Ana')
    await wrapper.get('textarea').setValue('Producer')
    await wrapper.get('select').setValue('admin')
    await wrapper.get('input[type="checkbox"]').setValue(true)

    expect([text.value, bio.value, role.value, agree.value]).toEqual([
      'Ana',
      'Producer',
      'admin',
      true,
    ])
    await expectNoA11yViolations(document.body)
  })
})
