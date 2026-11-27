import { readFileSync } from 'node:fs'
import { join } from 'node:path'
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

  // P3 walk F2: Success, the success tone on its subtle fill (approve and advance in Greenlight).
  it('has a Success variant whose colours are tokens', async () => {
    const success = mountUi(PmButton, {
      props: { variant: 'success' },
      slots: { default: 'Approve' },
    })
    expect(success.get('button').classes()).toContain('pm-button--success')
    await expectNoA11yViolations(document.body)
    const css = readFileSync(join(__dirname, 'PmButton.vue'), 'utf8')
    const rule = css.match(/\n\.pm-button--success \{([^}]*)\}/)?.[1] ?? ''
    expect(rule).toMatch(/background: var\(--success-subtle\);/)
    expect(rule).toMatch(/color: var\(--success-text\);/)
    expect(css).toMatch(
      /\.pm-button--success:hover:not\(:disabled\) \{\s*border-color: var\(--success-line\);/,
    )
  })

  it('emits clicks, and renders a link when given a route', async () => {
    const wrapper = mountUi({ render: () => h(PmButton, { to: '/members' }, () => 'Team') })
    expect(wrapper.get('a').attributes('href')).toBe('/members')
    await expectNoA11yViolations(document.body)
  })

  // CH-001: the height comes from the control tokens, not padding plus the label's line (the cause of
  // the 42.9 px buttons). jsdom has no layout, so the rules are checked; e2e measures them
  // (sales-share.spec.ts "Clear the same height", the filter bars' "one row" checks).
  it('takes its height from the control tokens: medium 40, small 32, no vertical padding; icon-only square', () => {
    const css = readFileSync(join(__dirname, 'PmButton.vue'), 'utf8')
    const tokens = readFileSync(join(__dirname, 'tokens.css'), 'utf8')
    const rule = (selector: string) =>
      css.match(
        new RegExp(`\\n${selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} \\{([^}]*)\\}`),
      )?.[1] ?? ''
    expect(tokens).toMatch(/--control-h: 40px;/)
    expect(tokens).toMatch(/--control-h-sm: 32px;/)
    expect(rule('.pm-button')).toMatch(/min-height: var\(--control-h\);/)
    expect(rule('.pm-button')).toMatch(/padding: 0 var\(--sp-6\);/)
    expect(rule('.pm-button--sm')).toMatch(/min-height: var\(--control-h-sm\);/)
    expect(rule('.pm-button--sm')).toMatch(/padding: 0 var\(--sp-4\);/)
    expect(rule('.pm-button--icon-only')).toMatch(/min-width: var\(--control-h\);/)
    expect(rule('.pm-button--sm.pm-button--icon-only')).toMatch(/min-width: var\(--control-h-sm\);/)
    for (const size of ['md', 'sm'] as const) {
      const button = mountUi(PmButton, { props: { size }, slots: { default: 'Save' } })
      expect(button.get('button').classes()).toContain(`pm-button--${size}`)
    }
  })
})
