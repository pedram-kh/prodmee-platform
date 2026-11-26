import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import type { PublicProjectCardResource } from '@/api/generated/prodmee'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi, testRouter } from '@/test/mount'
import PublicShowcasePage from './PublicShowcasePage.vue'

/*
 * CH-003: the client showcase as a carousel (DESIGN-SYSTEM.md §11 "Client showcase"). Each card shows
 * what the grid's card shows and opens the same page; no wrap; one project alone; the keys, the small
 * cards, the side and centre clicks; Show all in the address.
 */

const SC = 'sc_' + 'c'.repeat(43)
const card = (
  n: number,
  over: Partial<PublicProjectCardResource> = {},
): PublicProjectCardResource => ({
  id: `p${n}`,
  title: `Project ${n}`,
  format: { code: 'series', name: null },
  genre: { code: null, name: 'Coastal noir' },
  tagline: `Tagline ${n}.`,
  logline: `Logline ${n}.`,
  cover: null,
  ...over,
})
const five = [
  card(1, { cover: { card: 'https://s3.test/p1-card.jpg', hero: 'https://s3.test/p1-hero.jpg' } }),
  card(2, { tagline: null }),
  card(3, { format: null, genre: null, tagline: null, logline: null }),
  card(4),
  card(5),
]

const fetchMock = vi.fn()
function answer(status: number, body?: unknown): Response {
  return new Response(body === undefined ? '' : JSON.stringify(body), { status })
}

async function mountShowcase(projects: PublicProjectCardResource[], query = '') {
  fetchMock.mockResolvedValue(
    answer(200, {
      data: {
        title: 'Q4 slate',
        note: 'For you',
        company: { name: 'Gullio Films', logo: null },
        projects,
      },
    }),
  )
  const router = testRouter()
  router.addRoute({ path: '/s/:token', name: 'public-showcase', component: PublicShowcasePage })
  router.addRoute({
    path: '/s/:token/:projectId',
    name: 'public-showcase-project',
    component: { render: () => null },
  })
  await router.push(`/s/${SC}${query}`)
  const wrapper = mountUi(PublicShowcasePage, {
    global: { plugins: [createAppI18n('en'), router] },
  })
  await flushPromises()
  return { wrapper, router }
}

type Wrapper = Awaited<ReturnType<typeof mountShowcase>>['wrapper']
const centre = (w: Wrapper) =>
  Number(w.get('[data-test="public-showcase-carousel"]').attributes('data-index'))

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => vi.unstubAllGlobals())

describe('the client showcase carousel (CH-003)', () => {
  it("opens as a carousel; every card shows today's card fields and links to the project's page", async () => {
    const { wrapper } = await mountShowcase(five)

    expect(wrapper.find('[data-test="public-showcase-carousel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="public-showcase-projects"]').exists()).toBe(false)
    // The page around the list is unchanged.
    expect(wrapper.get('[data-test="public-company"]').text()).toContain('Gullio Films')
    expect(wrapper.text()).toContain('Shared by Gullio Films')
    expect(wrapper.text()).toContain('Q4 slate')
    expect(wrapper.text()).toContain('For you')

    const one = wrapper.get('[data-test="public-card-p1"]')
    expect(one.attributes('href')).toBe(`/s/${SC}/p1`)
    expect(one.get('.ccard__eyebrow').text()).toBe('Series · Coastal noir')
    expect(one.get('.ccard__title').text()).toBe('Project 1')
    expect(one.get('.ccard__hook').text()).toBe('Tagline 1.')
    expect(one.get('.ccard__cover').classes()).toContain('ccard__cover--image')
    expect(one.get('.ccard__cover').attributes('style')).toContain('p1-hero.jpg')
    // No tagline: the logline, as on the grid.
    expect(wrapper.get('[data-test="public-card-p2"] .ccard__hook').text()).toBe('Logline 2.')
    // No format, genre or hook: an empty eyebrow and no hook, as on the grid; the neutral cover.
    const three = wrapper.get('[data-test="public-card-p3"]')
    expect(three.get('.ccard__eyebrow').text()).toBe('')
    expect(three.find('.ccard__hook').exists()).toBe(false)
    expect(three.get('.ccard__cover').classes()).not.toContain('ccard__cover--image')
    // Every project once, never repeated.
    expect(wrapper.findAll('.carousel__item')).toHaveLength(5)
    expect(wrapper.findAll('[data-test="carousel-thumbs"] li')).toHaveLength(5)
    await expectNoA11yViolations(wrapper.element)
  })

  it('stops at the first and the last project: the buttons are disabled at the ends, no wrap', async () => {
    const { wrapper } = await mountShowcase(five)
    const prev = wrapper.get('[data-test="carousel-prev"]')
    const next = wrapper.get('[data-test="carousel-next"]')

    expect(centre(wrapper)).toBe(0)
    expect(prev.attributes('disabled')).toBeDefined()
    await prev.trigger('click')
    expect(centre(wrapper)).toBe(0)

    for (let i = 0; i < 6; i++) await next.trigger('click')
    expect(centre(wrapper)).toBe(4)
    expect(next.attributes('disabled')).toBeDefined()
    expect(prev.attributes('disabled')).toBeUndefined()
    expect(wrapper.get('[data-test="carousel-status"]').text()).toContain('5 of 5')
    expect(wrapper.get('[data-test="carousel-status"]').text()).toContain('Project 5')
  })

  it('moves with the arrow keys inside the carousel, without wrapping', async () => {
    const { wrapper } = await mountShowcase(five)
    const carousel = wrapper.get('[data-test="public-showcase-carousel"]')

    await carousel.trigger('keydown', { key: 'ArrowLeft' })
    expect(centre(wrapper)).toBe(0)
    await carousel.trigger('keydown', { key: 'ArrowRight' })
    await carousel.trigger('keydown', { key: 'ArrowRight' })
    expect(centre(wrapper)).toBe(2)
    await carousel.trigger('keydown', { key: 'ArrowLeft' })
    expect(centre(wrapper)).toBe(1)
  })

  it('a small card brings its project to the centre and is marked current; further cards are inert', async () => {
    const { wrapper } = await mountShowcase(five)

    expect(wrapper.get('[data-test="carousel-thumb-p1"]').attributes('aria-current')).toBe('true')
    expect(wrapper.get('[data-test="carousel-thumb-p4"]').attributes('aria-label')).toBe(
      'Go to Project 4',
    )
    expect(wrapper.get('[data-test="carousel-item-p4"]').attributes('inert')).toBeDefined()
    await wrapper.get('[data-test="carousel-thumb-p4"]').trigger('click')

    expect(centre(wrapper)).toBe(3)
    expect(wrapper.get('[data-test="carousel-thumb-p4"]').attributes('aria-current')).toBe('true')
    expect(
      wrapper.get('[data-test="carousel-thumb-p1"]').attributes('aria-current'),
    ).toBeUndefined()
    expect(wrapper.get('[data-test="carousel-item-p4"]').attributes('inert')).toBeUndefined()
    expect(wrapper.get('[data-test="carousel-item-p1"]').attributes('inert')).toBeDefined()
    // Only the centre card is in the tab order; side cards are previews.
    expect(wrapper.get('[data-test="public-card-p4"]').attributes('tabindex')).toBe('0')
    expect(wrapper.get('[data-test="public-card-p3"]').attributes('tabindex')).toBe('-1')
    expect(wrapper.get('[data-test="public-card-p3"]').attributes('aria-hidden')).toBe('true')
  })

  it("a side card's click centres it without opening; the centre card's click opens its page", async () => {
    const { wrapper, router } = await mountShowcase(five)

    await wrapper.get('[data-test="public-card-p2"]').trigger('click')
    await flushPromises()
    expect(centre(wrapper)).toBe(1)
    expect(router.currentRoute.value.name).toBe('public-showcase')

    await wrapper.get('[data-test="public-card-p2"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('public-showcase-project')
    expect(router.currentRoute.value.params.projectId).toBe('p2')
  })

  it('Show all is the grid as before, kept in the address (replaced) and switched back', async () => {
    const { wrapper, router } = await mountShowcase(five)
    const replace = vi.spyOn(router, 'replace')
    const push = vi.spyOn(router, 'push')

    expect(wrapper.get('[data-test="public-view-carousel"]').attributes('aria-pressed')).toBe(
      'true',
    )
    await wrapper.get('[data-test="public-view-all"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.query.view).toBe('all')
    expect(replace).toHaveBeenCalledTimes(1)
    expect(push).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="public-showcase-carousel"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-test="public-showcase-projects"] li')).toHaveLength(5)
    expect(wrapper.get('[data-test="public-view-all"]').attributes('aria-pressed')).toBe('true')
    await expectNoA11yViolations(wrapper.element)

    await wrapper.get('[data-test="public-view-carousel"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.view).toBeUndefined()
    expect(wrapper.find('[data-test="public-showcase-carousel"]').exists()).toBe(true)
  })

  it('?view=all in the address opens Show all', async () => {
    const { wrapper } = await mountShowcase(five, '?view=all')

    expect(wrapper.findAll('[data-test="public-showcase-projects"] li')).toHaveLength(5)
    expect(wrapper.get('[data-test="public-card-p1"]').attributes('href')).toBe(`/s/${SC}/p1`)
    await expectNoA11yViolations(wrapper.element)
  })

  it('F2: the centred project is kept in the address (replaced) and opens the carousel on it', async () => {
    const { wrapper, router } = await mountShowcase(five, '?project=p3')
    const replace = vi.spyOn(router, 'replace')
    const push = vi.spyOn(router, 'push')

    expect(centre(wrapper)).toBe(2)
    await wrapper.get('[data-test="carousel-next"]').trigger('click')
    await flushPromises()

    expect(centre(wrapper)).toBe(3)
    expect(router.currentRoute.value.query.project).toBe('p4')
    expect(replace).toHaveBeenCalledTimes(1)
    expect(push).not.toHaveBeenCalled()

    // Show all keeps the place, and so does coming back to the carousel.
    await wrapper.get('[data-test="public-view-all"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ project: 'p4', view: 'all' })
  })

  it('F2: an id that is not in the showcase opens the first project', async () => {
    const { wrapper } = await mountShowcase(five, '?project=nope')
    expect(centre(wrapper)).toBe(0)
  })

  it('one project: a single centred card; no arrows, no small cards, no switch', async () => {
    const { wrapper } = await mountShowcase([card(1)], '?view=all')

    expect(wrapper.find('[data-test="public-showcase-carousel"]').exists()).toBe(true)
    expect(wrapper.findAll('.carousel__item')).toHaveLength(1)
    expect(wrapper.get('[data-test="public-card-p1"]').attributes('tabindex')).toBe('0')
    expect(wrapper.find('[data-test="carousel-prev"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="carousel-next"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="carousel-thumbs"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="public-view-switch"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })
})
