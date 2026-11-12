// Accessibility check for component and page specs (P1-03, D7). Runs axe-core on a mounted
// element and fails with the rule ids and targets. Colour contrast is off here because jsdom
// cannot compute styles; tokens.spec.ts checks the token pairs and Playwright runs the full axe set.
import axe from 'axe-core'
import { expect } from 'vitest'

export async function expectNoA11yViolations(element: Element): Promise<void> {
  const result = await axe.run(element, {
    rules: { 'color-contrast': { enabled: false }, region: { enabled: false } },
  })
  const violations = result.violations.map(
    (v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`,
  )
  expect(violations).toEqual([])
}
