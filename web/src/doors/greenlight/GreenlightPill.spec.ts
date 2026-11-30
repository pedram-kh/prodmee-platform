import { describe, expect, it } from 'vitest'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import GreenlightPill from './GreenlightPill.vue'

/*
 * CH-009 F10: a greenlight status outside the pipeline page names itself, "Greenlight · <status>",
 * with the gavel, from the one status table; the word once when it is the prefix (Spanish
 * "Luz verde"); compact shows the gavel and the word, the full text its accessible name.
 */
describe('GreenlightPill', () => {
  it.each([
    ['open', 'Greenlight · In progress', 'pm-badge--info'],
    ['greenlit', 'Greenlight · Greenlit', 'pm-badge--success'],
    ['passed', 'Greenlight · Not approved', 'pm-badge--danger'],
  ])('%s reads "%s" in its status tone, with the gavel', async (status, text, tone) => {
    const wrapper = mountUi(GreenlightPill, { props: { status } })
    expect(wrapper.text()).toBe(text)
    expect(wrapper.classes()).toContain(tone)
    expect(wrapper.find('svg').exists()).toBe(true)
    expect(wrapper.attributes('title')).toBe(text)
    await expectNoA11yViolations(wrapper.element)
  })

  it.each([
    ['open', 'Luz verde · En curso'],
    ['passed', 'Luz verde · No aprobado'],
    // The status word is the prefix itself: said once, not "Luz verde · Luz verde".
    ['greenlit', 'Luz verde'],
  ])('Spanish: %s reads "%s"', (status, text) => {
    const wrapper = mountUi(GreenlightPill, { props: { status } }, 'es')
    expect(wrapper.text()).toBe(text)
  })

  it('compact: the gavel and the word; the full text for screen readers and as its title', () => {
    const wrapper = mountUi(GreenlightPill, { props: { status: 'open', compact: true } })
    expect(wrapper.get('.gl-pill__word').text()).toBe('In progress')
    expect(wrapper.get('.visually-hidden').text()).toBe('Greenlight · In progress')
    expect(wrapper.attributes('title')).toBe('Greenlight · In progress')
  })

  it('an unknown status shows nothing', () => {
    const wrapper = mountUi(GreenlightPill, { props: { status: 'nonsense' } })
    expect(wrapper.find('[data-test="greenlight-pill"]').exists()).toBe(false)
  })
})
