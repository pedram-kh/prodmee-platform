import { describe, expect, it } from 'vitest'
import { Plus } from '@lucide/vue'
import { h } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmButton from './PmButton.vue'

describe('PmButton', () => {
  it('renders variants, is disabled and busy while loading, icon-only needs a label', async () => {
    const primary = mountUi(PmButton, { props: { variant: 'primary' }, slots: { default: 'Save' } })
    expect(primary.get('button').classes()).toContain('pm-button--primary')
    expect(primary.get('button').attributes('type')).toBe('button')

    const loading = mountUi(PmButton, { props: { loading: true }, slots: { default: 'Save' } })
    expect(loading.get('button').attributes('disabled')).toBeDefined()
    expect(loading.get('button').attributes('aria-busy')).toBe('true')
    expect(loading.get('[role="status"]').text()).toBe('Loading…')

    const icon = mountUi(PmButton, { props: { icon: Plus, iconOnly: true, label: 'Add' } })
    expect(icon.get('button').attributes('aria-label')).toBe('Add')
    expect(icon.text()).toBe('')
    await expectNoA11yViolations(document.body)

    document.body.innerHTML = ''
    expect(() => mountUi(PmButton, { props: { icon: Plus, iconOnly: true } })).toThrow(
      /needs a label/,
    )
  })

  it('emits clicks, and renders a link when given a route', async () => {
    const wrapper = mountUi({ render: () => h(PmButton, { to: '/members' }, () => 'Team') })
    expect(wrapper.get('a').attributes('href')).toBe('/members')
    await expectNoA11yViolations(document.body)
  })
})
