import { describe, expect, it } from 'vitest'

import { V1CompanyActivityEvent } from '@/api/generated/prodmee'
import en from '@/i18n/en.json'
import es from '@/i18n/es.json'
import { COMPANY_EVENTS } from './activityText'

type Tree = Record<string, unknown>
const at = (tree: Tree, path: string): unknown =>
  path.split('.').reduce<unknown>((node, key) => (node as Tree | undefined)?.[key], tree)

describe('activity events (plan T5)', () => {
  it("are the API's company events, each with an EN and ES sentence and name", () => {
    expect([...COMPANY_EVENTS].sort()).toEqual(Object.values(V1CompanyActivityEvent).sort())
    for (const code of COMPANY_EVENTS) {
      for (const tree of [en, es] as Tree[]) {
        expect(typeof at(tree, `activity.events.${code}`), code).toBe('string')
        expect(typeof at(tree, `activity.eventNames.${code}`), code).toBe('string')
      }
    }
  })
})
