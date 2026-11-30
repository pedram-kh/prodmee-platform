// P2-05 walk F1 (Pedram and Claude): the filter bars of the Projects list and the Board fit one line
// at 1280, 1440 and 1920 px: Search, Format, Genre, People (and Stage on the list), "More filters",
// Clear and "N shown". Origin, Budget, Co-production and Archived are in the "More filters" popover;
// its button counts the ones set and Clear resets them. The list uses the Board's content width.
// Below 1280 px the bar wraps without sideways scroll; at 375 px (the phone project) the menu works.
import type { Locator, Page } from '@playwright/test'

import {
  expect,
  expectAccessible,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
} from './support'

const WIDE = [1280, 1440, 1920]
const BOARD = [
  'filter-search',
  'filter-format',
  'filter-genre',
  'filter-people',
  'filter-more',
  'filter-clear',
  'filter-shown',
]
// CH-001 part 4 (Pedram: A): the list's Stage is under "More filters", so the list's bar is the
// Board's (was: Stage in the list's bar, between People and More filters).
const LIST = BOARD

/** The bar's own children (the controls, Clear and "N shown"), each with its box. */
async function barItems(bar: Locator) {
  return bar.evaluate((el) =>
    Array.from(el.children)
      .map((c) => {
        const r = c.getBoundingClientRect()
        const test =
          c.getAttribute('data-test') ??
          c.querySelector('[data-test]')?.getAttribute('data-test') ??
          c.className
        return { test, top: r.top, bottom: r.bottom, width: r.width }
      })
      .filter((r) => r.width > 0),
  )
}

async function expectOneRow(page: Page, where: string, controls: string[]): Promise<void> {
  const bar = page.getByTestId('project-filters')
  for (const width of WIDE) {
    await page.setViewportSize({ width, height: 900 })
    await expect(bar).toBeVisible()
    const items = await barItems(bar)
    expect(
      items.map((i) => i.test),
      `${where} at ${width}: the bar's controls`,
    ).toEqual(controls)
    const middle = (i: { top: number; bottom: number }) => (i.top + i.bottom) / 2
    for (const item of items) {
      expect(
        Math.abs(middle(item) - middle(items[0]!)),
        `${where} at ${width}: ${item.test} shares the first row ${JSON.stringify(items)}`,
      ).toBeLessThan(4)
    }
  }
  // Below 1280 px it wraps cleanly: neither the bar nor the page scrolls sideways.
  await page.setViewportSize({ width: 1024, height: 900 })
  expect(await bar.evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(0)
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    ),
  ).toBeLessThanOrEqual(0)
}

/** A filter set inside "More filters" is counted on its button, and Clear resets it. */
async function expectMoreMenu(page: Page, es: boolean, withStage = false): Promise<void> {
  const more = page.getByTestId('filter-more')
  await expect(more).toHaveText(es ? 'Más filtros' : 'More filters')
  await more.click()
  const panel = page.getByTestId('filter-more-panel')
  await expect(panel).toBeVisible()
  await expect(page.getByTestId('filter-origin')).toBeVisible()
  await expect(page.getByTestId('filter-budget')).toBeVisible()
  // CH-001 part 4: on the list, Stage is in this panel.
  await expect(panel.getByTestId('filter-stage')).toHaveCount(withStage ? 1 : 0)
  // CH-009 F11c: "Prod type" replaced the co-production filter.
  await page.getByTestId('filter-prod-type').selectOption('proprietary')
  await expect(page).toHaveURL(/prodType=proprietary/)
  await expect(more).toHaveText(es ? 'Más filtros · 1' : 'More filters · 1')
  await expectAccessible(page)
  await page.keyboard.press('Escape')
  await expect(panel).toBeHidden()
  await expect(more).toBeFocused()
  await page.getByTestId('filter-clear').click()
  await expect(page).not.toHaveURL(/prodType=/)
  await expect(more).toHaveText(es ? 'Más filtros' : 'More filters')
}

/** P2-06 walk 1 (F4): the search box's hint is shown whole, not cut, at this width. */
async function expectHintFits(page: Page): Promise<void> {
  const fit = await page.getByTestId('filter-search').evaluate((element) => {
    const input = (element instanceof HTMLInputElement ? element : element.querySelector('input'))!
    const style = getComputedStyle(input)
    const context = document.createElement('canvas').getContext('2d')!
    context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`
    const room = input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
    return { text: input.placeholder, needs: context.measureText(input.placeholder).width, room }
  })
  expect(fit.needs, `"${fit.text}" needs ${fit.needs}px, has ${fit.room}px`).toBeLessThanOrEqual(
    fit.room,
  )
}

test('the filter bars: one row from 1280 px, the rest under "More filters", for an owner and a member', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const es = info.project.metadata.locale === 'es'
  const phone = project === 'phone'
  const { member } = run.people![project]!
  const checks = guard(page)

  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')

  if (phone) {
    // 375 px: the bar wraps, nothing scrolls sideways, and the menu works by touch.
    for (const path of ['/projects', '/slate']) {
      await page.goto(path)
      // CH-001 part 4: the list's Stage is in the More panel; the Board has none.
      await expectMoreMenu(page, es, path === '/projects')
      expect(
        await page.evaluate(
          () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
        ),
      ).toBeLessThanOrEqual(0)
    }
    await page.goto('/projects')
    await page.getByTestId('filter-more').click()
    await shot(page, info, '80-filters-more')
    await checks.assertClean()
    return
  }

  // The list uses the Board's content width: the same left edge and width.
  await page.setViewportSize({ width: 1920, height: 900 })
  await page.goto('/slate')
  const boardBox = await page.getByTestId('project-filters').boundingBox()
  await expectOneRow(page, 'owner board', BOARD)
  await expectMoreMenu(page, es)
  await page.setViewportSize({ width: 1920, height: 900 })
  await page.goto('/projects')
  const listBox = await page.getByTestId('project-filters').boundingBox()
  expect(Math.abs(listBox!.x - boardBox!.x)).toBeLessThan(1)
  expect(Math.abs(listBox!.width - boardBox!.width)).toBeLessThan(1)
  await expectOneRow(page, 'owner list', LIST)
  await page.setViewportSize({ width: 1280, height: 800 })
  await expectMoreMenu(page, es, true)
  await expect(page.locator('[data-test^="project-row-"]').first()).toBeVisible()
  await expectHintFits(page)
  await shot(page, info, '80-filters-list-1280')
  await page.getByTestId('filter-more').click()
  await shot(page, info, '81-filters-more-1280')
  await page.keyboard.press('Escape')
  await page.goto('/slate')
  await expect(page.getByTestId('project-filters')).toBeVisible()
  await shot(page, info, '82-filters-board-1280')
  await checks.assertClean()

  const memberContext = await secondPerson(browser, info)
  const mine = await memberContext.newPage()
  const memberChecks = guard(mine)
  await mine.goto('/')
  await signInByCode(mine, member.email, es ? 'es' : 'en')
  await expect(mine.getByTestId('greeting')).toBeVisible()
  await mine.goto('/projects')
  await expectOneRow(mine, 'member list', LIST)
  await mine.goto('/slate')
  await expectOneRow(mine, 'member board', BOARD)
  await mine.setViewportSize({ width: 1280, height: 800 })
  await expectMoreMenu(mine, es)
  await memberChecks.assertClean()
  await memberContext.close()
})
