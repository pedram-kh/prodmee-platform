import { describe, expect, it } from 'vitest'
import { h, ref, type Component } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmSwitch from './PmSwitch.vue'

// P1-07 walk F7: the design system's on/off switch.
describe('PmSwitch', () => {
  it('is a button with role="switch", named by its label, and says its state', async () => {
    const on = ref(false)
    const wrapper = mountUi({
      render: () =>
        h(PmSwitch as Component, {
          label: 'Sícala',
          modelValue: on.value,
          'onUpdate:modelValue': (v: boolean) => (on.value = v),
        }),
    })
    const control = wrapper.get('[role="switch"]')
    // A native button: Space and Enter activate it, and it takes the global focus ring.
    expect(control.element.tagName).toBe('BUTTON')
    expect(control.attributes('type')).toBe('button')
    expect(control.attributes('aria-checked')).toBe('false')
    expect(wrapper.get(`label[for="${control.attributes('id')}"]`).text()).toBe('Sícala')
    expect(wrapper.get('.pm-switch__state').text()).toBe('Off')
    await expectNoA11yViolations(wrapper.element)

    await control.trigger('click')
    expect(on.value).toBe(true)
    expect(control.attributes('aria-checked')).toBe('true')
    expect(wrapper.get('.pm-switch__state').text()).toBe('On')
    await expectNoA11yViolations(wrapper.element)

    // The label toggles it too.
    ;(wrapper.get('label').element as HTMLLabelElement).click()
    await wrapper.vm.$nextTick()
    expect(on.value).toBe(false)
  })

  it('shows what the parent holds: a refused change leaves it as it was', async () => {
    const asked: boolean[] = []
    const wrapper = mountUi({
      render: () =>
        h(PmSwitch as Component, {
          label: 'Outbound email',
          modelValue: true,
          'onUpdate:modelValue': (v: boolean) => asked.push(v),
        }),
    })
    await wrapper.get('[role="switch"]').trigger('click')
    expect(asked).toEqual([false])
    expect(wrapper.get('[role="switch"]').attributes('aria-checked')).toBe('true')
  })

  it('does nothing while disabled or busy', async () => {
    const asked: boolean[] = []
    const make = (props: Record<string, unknown>) =>
      mountUi({
        render: () =>
          h(PmSwitch as Component, {
            label: 'Sícala',
            modelValue: false,
            'onUpdate:modelValue': (v: boolean) => asked.push(v),
            ...props,
          }),
      })
    const disabled = make({ disabled: true })
    expect(disabled.get('[role="switch"]').attributes('disabled')).toBeDefined()
    await disabled.get('[role="switch"]').trigger('click')
    const busy = make({ busy: true })
    expect(busy.get('[role="switch"]').attributes('aria-busy')).toBe('true')
    await busy.get('[role="switch"]').trigger('click')
    expect(asked).toEqual([])
  })

  it('says its state in Spanish', () => {
    const wrapper = mountUi(
      PmSwitch as Component,
      { props: { label: 'Sícala', modelValue: true } },
      'es',
    )
    expect(wrapper.get('.pm-switch__state').text()).toBe('Activado')
  })
})
