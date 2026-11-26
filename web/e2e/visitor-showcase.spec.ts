// CH-003: a client opens a showcase as a carousel (DESIGN-SYSTEM.md §11 "Client showcase"). Moves by
// button, key, small card, side-card click and drag or swipe; opens the centre project; Show all and
// back; one project. Named to run after the specs that count an owner's projects (it makes five).
import type { Locator, Page } from '@playwright/test'

import {
  FIXTURES,
  expect,
  expectAccessible,
  expectAccessibleCarousel,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  test,
} from './support'

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  if (await page.getByTestId('menu-button').isVisible()) await page.keyboard.press('Escape')
}

/** A call to the API with this browser's own sign-in and company (setup only). */
async function api(page: Page, method: string, path: string, body?: unknown) {
  return page.evaluate(
    async ({ method, path, body }) => {
      const response = await fetch(`/api/v1${path}`, {
        method,
        headers: {
          Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
          'X-Company': localStorage.getItem('prodmee.company') ?? '',
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      })
      const text = await response.text()
      return { status: response.status, data: text ? (JSON.parse(text) as unknown) : null }
    },
    { method, path, body },
  )
}

const noHorizontalScroll = (page: Page) =>
  page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)

/** The centre's position, read from the carousel itself. */
async function expectCentre(
  carousel: Locator,
  index: number,
  of: number,
  title: string,
  es: boolean,
) {
  await expect(carousel).toHaveAttribute('data-index', String(index))
  await expect(carousel.getByTestId('carousel-status')).toContainText(
    es ? `${index + 1} de ${of}` : `${index + 1} of ${of}`,
  )
  await expect(carousel.getByTestId('carousel-status')).toContainText(title)
  // The turn (up to 480 ms) has finished before anything is measured, checked or photographed.
  await carousel
    .page()
    .evaluate(() =>
      Promise.all(document.getAnimations().map((a) => a.finished.catch(() => undefined))),
    )
}

test('a client moves through a showcase carousel, opens the centre project, shows all (CH-003)', async ({
  page,
  browser,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const es = String(info.project.metadata.locale) === 'es'
  const phone = info.project.name === 'phone'
  const checks = guard(page)
  await intoAcme(page, es)

  // Five projects (two with a cover), a showcase of all five and one of the first only.
  const titles = [1, 2, 3, 4, 5].map((n) => `Carousel ${n} ${info.project.name} ${run.id}`)
  const ids: string[] = []
  for (const [n, title] of titles.entries()) {
    const created = await api(page, 'POST', '/projects', {
      title,
      format: { code: n % 2 ? 'series' : 'film' },
      tagline: `Tagline ${n + 1}.`,
      logline: 'A lighthouse keeper refuses to leave.',
    })
    expect(created.status).toBe(201)
    ids.push((created.data as { data: { id: string } }).data.id)
  }
  for (const [n, file] of [
    [0, 'photo-exif.jpg'],
    [2, 'photo-exif.jpg'],
  ] as const) {
    await page.goto(`/projects/${ids[n]}/edit`)
    await page
      .getByTestId('cover-edit')
      .getByTestId('image-input')
      .setInputFiles(`${FIXTURES}${file}`)
    await expect(page.getByTestId('cover-edit').getByTestId('logo-preview')).toBeVisible({
      timeout: 30_000,
    })
    await page.getByTestId('edit-save').click()
    await expect(page.getByTestId('project-hero')).toHaveClass(/sheet__hero--cover/)
  }
  const make = async (title: string, projectIds: string[]) => {
    const made = await api(page, 'POST', '/showcases', { title, projectIds })
    expect(made.status).toBe(201)
    return new URL((made.data as { data: { url: string } }).data.url).pathname
  }
  const five = await make(`Five ${run.id}`, ids)
  const one = await make(`One ${run.id}`, [ids[0]!])
  await checks.assertClean()

  // The client, signed out.
  const outContext = await secondPerson(browser, info)
  const client = await outContext.newPage()
  const clientChecks = guard(client)
  await client.goto(five)
  // The visitor reads the page in the project's language (the phone in Spanish): the page's own switch.
  if (es) await client.getByTestId('locale-es').click()
  const carousel = client.getByTestId('public-showcase-carousel')
  await expect(carousel).toBeVisible()
  await expect(client.getByTestId('public-showcase-projects')).toHaveCount(0)
  await expect(client.getByTestId('public-view-carousel')).toHaveAttribute('aria-pressed', 'true')
  await expectCentre(carousel, 0, 5, titles[0]!, es)
  await expect(client.getByTestId('carousel-prev')).toBeDisabled()
  await expect(client.getByTestId('carousel-next')).toBeEnabled()
  await expect(client.getByTestId('carousel-thumbs').locator('li')).toHaveCount(5)
  await expect(client.getByTestId(`carousel-thumb-${ids[0]}`)).toHaveAttribute(
    'aria-current',
    'true',
  )
  // Every card's own content: format, title, tagline; real links to the project's page.
  const firstCard = client.getByTestId(`public-card-${ids[0]}`)
  await expect(firstCard).toContainText(titles[0]!)
  await expect(firstCard).toContainText('Tagline 1.')
  await expect(firstCard).toHaveAttribute('href', `${five}/${ids[0]}`)
  // Two to a side at most: the fourth and fifth cannot be reached by Tab or a screen reader.
  await expect(client.getByTestId(`carousel-item-${ids[3]}`)).toHaveAttribute('inert', '')
  await expect(client.getByTestId(`carousel-item-${ids[2]}`)).not.toHaveAttribute('inert', '')
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAccessibleCarousel(client)
  await shot(client, info, 'c3-01-carousel-first')

  // By button.
  await client.getByTestId('carousel-next').click()
  await expectCentre(carousel, 1, 5, titles[1]!, es)
  // By key, with focus on the centre card: focus follows the new centre card.
  await client.getByTestId(`public-card-${ids[1]}`).focus()
  await client.keyboard.press('ArrowRight')
  await expectCentre(carousel, 2, 5, titles[2]!, es)
  await expect(client.getByTestId(`public-card-${ids[2]}`)).toBeFocused()
  await client.keyboard.press('ArrowLeft')
  await client.keyboard.press('ArrowRight')
  await expectCentre(carousel, 2, 5, titles[2]!, es)
  await expect(client).toHaveURL(new RegExp(`${five}$`))
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAccessibleCarousel(client)
  await shot(client, info, 'c3-02-carousel-middle')

  // By small card, to the last: Next is disabled and the arrow key does not wrap.
  await client.getByTestId(`carousel-thumb-${ids[4]}`).click()
  await expectCentre(carousel, 4, 5, titles[4]!, es)
  await expect(client.getByTestId('carousel-next')).toBeDisabled()
  await expect(client.getByTestId('carousel-prev')).toBeEnabled()
  await client.getByTestId(`public-card-${ids[4]}`).focus()
  await client.keyboard.press('ArrowRight')
  await expectCentre(carousel, 4, 5, titles[4]!, es)
  await expect(client.getByTestId(`carousel-thumb-${ids[4]}`)).toHaveAttribute(
    'aria-current',
    'true',
  )
  await expectAccessibleCarousel(client)
  await shot(client, info, 'c3-03-carousel-last')

  // A side card's click brings it to the centre and does not open it.
  await client.getByTestId(`public-card-${ids[3]}`).click()
  await expectCentre(carousel, 3, 5, titles[3]!, es)
  await expect(client).toHaveURL(new RegExp(`${five}$`))

  // A drag (desktop) or a swipe (phone) to the left moves to the next; it never opens a project.
  const box = (await client.getByTestId(`public-card-${ids[3]}`).boundingBox())!
  const y = box.y + box.height / 2
  const from = box.x + box.width * 0.75
  const to = box.x + box.width * 0.05
  if (phone) {
    const cdp = await client.context().newCDPSession(client)
    const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', x: number) =>
      cdp.send('Input.dispatchTouchEvent', {
        type,
        touchPoints: type === 'touchEnd' ? [] : [{ x, y }],
      })
    await touch('touchStart', from)
    for (let step = 1; step <= 8; step++) await touch('touchMove', from + ((to - from) * step) / 8)
    await touch('touchEnd', to)
  } else {
    await client.mouse.move(from, y)
    await client.mouse.down()
    await client.mouse.move(to, y, { steps: 8 })
    await client.mouse.up()
  }
  await expectCentre(carousel, 4, 5, titles[4]!, es)
  await expect(client).toHaveURL(new RegExp(`${five}$`))
  await expect(client.getByTestId('public-one-pager')).toHaveCount(0)

  // The centre card opens its project; Back to the showcase.
  await client.getByTestId(`public-card-${ids[4]}`).click()
  await expect(client.getByTestId('public-one-pager')).toContainText(titles[4]!)
  await client.getByTestId('public-back').click()
  await expect(carousel).toBeVisible()

  // Show all: the grid, every project at once; kept in the address, replaced (not a new entry).
  const entries = await client.evaluate(() => history.length)
  await client.getByTestId('public-view-all').click()
  await expect(client).toHaveURL(new RegExp(`${five}\\?view=all$`))
  await expect(client.getByTestId('public-view-all')).toHaveAttribute('aria-pressed', 'true')
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
  await expect(carousel).toHaveCount(0)
  expect(await client.evaluate(() => history.length)).toBe(entries)
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAccessible(client)
  await shot(client, info, 'c3-04-show-all')
  await client.reload()
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
  await client.getByTestId('public-view-carousel').click()
  await expect(client).toHaveURL(new RegExp(`${five}$`))
  await expect(carousel).toBeVisible()

  // One project: a single centred card; no switch, no arrows, no small cards.
  await client.goto(one)
  await expect(carousel).toBeVisible()
  await expect(carousel.locator('.carousel__item')).toHaveCount(1)
  await expect(client.getByTestId(`public-card-${ids[0]}`)).toContainText(titles[0]!)
  await expect(client.getByTestId('public-view-switch')).toHaveCount(0)
  await expect(client.getByTestId('carousel-prev')).toHaveCount(0)
  await expect(client.getByTestId('carousel-thumbs')).toHaveCount(0)
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAccessible(client)
  await shot(client, info, 'c3-05-one-project')

  await clientChecks.assertClean()
  await outContext.close()
})
