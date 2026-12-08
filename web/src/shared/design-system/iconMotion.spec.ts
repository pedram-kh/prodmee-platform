// CH-001 icon hover (DESIGN-SYSTEM.md §8): the icon-only button and the sidebar's menu item carry
// the motion rule, transform only, off when disabled and under reduced motion. jsdom applies no
// :hover, so the rules are read from the components' styles, as tokens.spec.ts reads tokens.css.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

import { Plus } from '@lucide/vue'

import { mountUi } from '@/test/mount'
import PmButton from './PmButton.vue'

const style = (file: string) => {
  const source = readFileSync(join(__dirname, file), 'utf8')
  return source.slice(source.indexOf('<style'))
}
const tokens = readFileSync(join(__dirname, 'tokens.css'), 'utf8')
const button = style('PmButton.vue')
// P4 walk fixes Z1: the nav items' styles moved from NavMenu.vue into nav.css (shared with NavGroup),
// a global file, so the icon is `.pm-icon` there rather than `:deep(.pm-icon)`. The rules are the same.
const nav = readFileSync(join(__dirname, '../layout/nav.css'), 'utf8')
/** The declarations of the first rule whose selector is exactly this one. */
function rule(css: string, selector: string): string {
  const at = css.indexOf(`${selector} {`)
  expect(at, `a rule for ${selector}`).toBeGreaterThan(-1)
  return css.slice(css.indexOf('{', at) + 1, css.indexOf('}', at))
}
/** The reduced-motion block. */
function reduced(css: string): string {
  const at = css.indexOf('@media (prefers-reduced-motion: reduce)')
  expect(at, 'a reduced-motion block').toBeGreaterThan(-1)
  return css.slice(at, css.indexOf('}\n}', at) + 3)
}

describe('icon hover and press (DESIGN-SYSTEM.md §8)', () => {
  it('the tokens: grow 10% and lift 2px; press to 96%; the menu icon grows 6%, no lift', () => {
    expect(tokens).toContain('--icon-hover: scale(1.1) translateY(-2px);')
    expect(tokens).toContain('--icon-press: scale(0.96);')
    expect(tokens).toContain('--nav-icon-hover: scale(1.06);')
  })

  it("an icon-only button's icon: 150ms on transform only; hover and press, never when disabled", () => {
    expect(rule(button, '.pm-button--icon-only .pm-icon')).toContain(
      'transition: transform var(--t-fast) ease;',
    )
    expect(rule(button, '.pm-button--icon-only:hover:not(:disabled) .pm-icon')).toContain(
      'transform: var(--icon-hover);',
    )
    expect(rule(button, '.pm-button--icon-only:active:not(:disabled) .pm-icon')).toContain(
      'transform: var(--icon-press);',
    )
    expect(reduced(button)).toContain('transform: none;')
    expect(reduced(button)).toContain('transition: none;')
    // Only the icon moves: every rule that transforms targets the icon, never the button.
    for (const [, selector, body] of button.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
      if (/(^|[^-])transform:/.test(body!)) expect(selector, selector).toContain('.pm-icon')
    }
  })

  it('the icon-only button renders the icon the rule targets', () => {
    const wrapper = mountUi(PmButton, { props: { icon: Plus, iconOnly: true, label: 'Add' } })
    expect(wrapper.classes()).toContain('pm-button--icon-only')
    expect(wrapper.find('.pm-icon').exists()).toBe(true)
    expect(wrapper.attributes('title')).toBe('Add')
  })

  it("a sidebar item's icon grows gently on hover; the row and its label do not move", () => {
    expect(rule(nav, '.nav__item .pm-icon')).toContain('transition: transform var(--t-fast) ease;')
    expect(rule(nav, '.nav__item:hover .pm-icon')).toContain('transform: var(--nav-icon-hover);')
    expect(rule(nav, '.nav__item')).not.toContain('transform')
    expect(rule(nav, '.nav__item:hover')).not.toContain('transform')
    expect(reduced(nav)).toContain('transform: none;')
  })
})
