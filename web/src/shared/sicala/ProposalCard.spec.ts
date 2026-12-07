import { describe, expect, it } from 'vitest'

import type { ToolRunResource } from '@/api/generated/prodmee'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProposalCard from './ProposalCard.vue'

/*
 * P2-06 C-S2 (C6): a project change's card shows the server's own values (old → new) under the
 * field names, and the tool's title. No text from the model reaches it.
 */
const run = (summary: Record<string, string>, tool = 'update_project'): ToolRunResource => ({
  id: 'r1',
  tool,
  risk: 'write',
  status: 'proposed',
  reason: null,
  error: null,
  summary,
  link: null,
})

describe('ProposalCard', () => {
  it('names the tool and lists each field as old → new', async () => {
    const wrapper = mountUi(ProposalCard, {
      props: {
        run: run({ project: 'Faro', format: 'Series → Film', logline: '— → A keeper stays on.' }),
        busy: false,
      },
    })
    expect(wrapper.text()).toContain('Change a project')
    const labels = wrapper.findAll('dt').map((d) => d.text())
    expect(labels).toEqual(['Project', 'Format', 'Logline'])
    expect(wrapper.get('[data-test="proposal-format"]').text()).toBe('Series → Film')
    await expectNoA11yViolations(wrapper.element)
  })

  it('P4 run 3: an offer card names each term after "Term"', () => {
    const wrapper = mountUi(ProposalCard, {
      props: {
        run: run(
          { story: 'La frontera', dealType: 'Option', 'terms.Option fee': '$6,000', note: 'Hi' },
          'content_make_offer',
        ),
        busy: false,
      },
    })
    expect(wrapper.text()).toContain('Make an offer')
    expect(wrapper.findAll('dt').map((d) => d.text())).toEqual([
      'Story',
      'Deal',
      'Term · Option fee',
      'Note',
    ])
  })

  it('puts a person on several projects in one card', () => {
    const wrapper = mountUi(ProposalCard, {
      props: {
        run: run(
          { person: 'Lucía Pérez (Member)', projects: 'Faro, Costa Norte' },
          'add_project_people',
        ),
        busy: false,
      },
    })
    expect(wrapper.text()).toContain('Put a person on projects')
    expect(wrapper.get('[data-test="proposal-projects"]').text()).toBe('Faro, Costa Norte')
  })
})
