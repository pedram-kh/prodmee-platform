import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectCard from './ProjectCard.vue'
import { card } from './fixtures'

/*
 * CH-001 part 3 (Rule 0): the restyled card still shows every field today's card shows: the cover,
 * the format and genre, Coprod, the owner company, the title, the hook, the people and "+N", the
 * budget, the progress, and the move menu; in today's order, with every data-test.
 */
function mounted(overrides: Parameters<typeof card>[0], canMove = true) {
  return mountUi(ProjectCard, {
    props: {
      project: card(overrides),
      stages: ['idea', 'packaging'],
      canMove,
      draggable: false,
      picked: false,
    },
    global: {
      plugins: [
        createAppI18n('en'),
        createRouter({
          history: createMemoryHistory(),
          routes: [
            { path: '/:any(.*)*', component: { render: () => null } },
            { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
          ],
        }),
      ],
    },
  })
}

const people = ['Gala Díaz', 'Juan M', 'Sara G', 'Sol T'].map((name, i) => ({
  id: `u${i}`,
  name,
  photo: null,
  external: false,
  companyId: 'acme',
  direct: true,
  via: [],
}))

describe('ProjectCard (CH-001 part 3)', () => {
  it("renders every field of today's card, in today's order", async () => {
    const wrapper = mounted({
      cover: { card: '/cover-card.jpg', hero: '/cover-hero.jpg' },
      coprod: true,
      // CH-009 F11d: the tag follows the production type, no longer the sharing.
      productionType: 'coproduction',
      sharedBy: { id: 'acme', name: 'Acme Films' },
      audience: 'partner_edit',
      tagline: 'Beautiful, and different.',
      budgetTier: '10_20m',
      people,
      peopleCount: 11,
      checklist: { done: 4, total: 27 },
    })

    expect(wrapper.get('[data-test="card-cover"]').attributes('src')).toBe('/cover-card.jpg')
    expect(wrapper.get('[data-test="card-kind"]').text()).toBe('Series · Thriller')
    expect(wrapper.get('[data-test="card-coprod"]').text()).toBe('Coprod')
    expect(wrapper.get('[data-test="card-owner"]').text()).toBe('Acme Films')
    expect(wrapper.get('[data-test="card-title"]').text()).toBe('The Invisible Border')
    expect(wrapper.get('[data-test="card-hook"]').text()).toBe('Beautiful, and different.')
    const row = wrapper.get('[data-test="card-row"]')
    expect(row.findAll('[data-test="avatar"]')).toHaveLength(4)
    expect(row.get('[data-test="people-more"]').text()).toBe('+7')
    expect(row.get('[data-test="card-budget"]').text()).toBe('$10–20M')
    expect(wrapper.get('[data-test="card-progress"]').text()).toBe('15%')
    expect(wrapper.get('[data-test="card-move"]').attributes('aria-label')).toBe(
      'Move The Invisible Border',
    )

    const link = wrapper.get('[data-test="card-link"]')
    const order = [...link.element.children].map((e) => e.getAttribute('data-test') ?? e.className)
    expect(order).toEqual([
      'card-cover',
      'card__head',
      'card-title',
      'card-hook',
      'card-row',
      'card-progress',
    ])
    expect(wrapper.get('.card').classes()).toEqual(
      expect.arrayContaining(['card--movable', 'card--cover']),
    )
    await expectNoA11yViolations(wrapper.element)
  })

  it('a card with none of the optional fields shows the title only, and no move menu when it cannot move', () => {
    const wrapper = mounted(
      { budgetTier: null, tagline: null, logline: null, format: null, genre: null } as never,
      false,
    )
    expect(wrapper.find('[data-test="card-cover"]').exists()).toBe(false)
    expect(wrapper.find('.card__head').exists()).toBe(false)
    expect(wrapper.get('[data-test="card-title"]').text()).toBe('The Invisible Border')
    expect(wrapper.find('[data-test="card-row"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-progress"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="card-move"]').exists()).toBe(false)
  })

  // P3 walk F7: the greenlight status as a pill, sized to its word, under the label row; nothing
  // else on the card moves; none when the API sends null (no pipeline, or not the own company's).
  it('shows the greenlight status as a pill when the card has one, and nothing when it is null', async () => {
    const wrapper = mounted({ greenlight: { status: 'open', stage: 'gutcheck' } })
    const pill = wrapper.get('[data-test="card-greenlight"]')
    // CH-009 F10: the pill names itself, with the gavel.
    expect(pill.text()).toBe('Greenlight · In progress')
    expect(pill.find('svg').exists()).toBe(true)
    expect(pill.classes()).toEqual(expect.arrayContaining(['pm-badge--pill', 'pm-badge--info']))
    expect(pill.attributes('title')).toBe('Gut-check and sign-off')
    expect(pill.element.parentElement?.classList).toContain('card__head')
    const link = wrapper.get('[data-test="card-link"]')
    expect(
      [...link.element.children].map((e) => e.getAttribute('data-test') ?? e.className),
    ).toEqual(['card__head', 'card-title', 'card-hook', 'card-row'])
    await expectNoA11yViolations(wrapper.element)

    const passed = mounted({ greenlight: { status: 'passed', stage: 'committee' } })
    expect(passed.get('[data-test="card-greenlight"]').text()).toContain('Not approved')
    expect(passed.get('[data-test="card-greenlight"]').classes()).toContain('pm-badge--danger')
    const greenlit = mounted({ greenlight: { status: 'greenlit', stage: 'committee' } })
    expect(greenlit.get('[data-test="card-greenlight"]').text()).toContain('Greenlit')

    const none = mounted({ greenlight: null })
    expect(none.find('[data-test="card-greenlight"]').exists()).toBe(false)
    // Without format, genre, Coprod or owner, the pill alone still has its row.
    const alone = mounted({
      format: null,
      genre: null,
      greenlight: { status: 'open', stage: 'initial' },
    } as never)
    expect(alone.get('.card__head [data-test="card-greenlight"]').text()).toContain('In progress')
  })
})
