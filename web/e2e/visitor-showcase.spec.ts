// CH-003: a client opens a showcase as a carousel (DESIGN-SYSTEM.md §11 "Client showcase"). Moves by
// button, key, small card, side-card click and drag or swipe; opens the centre project; Show all and
// back; one project. Named to run after the specs that count an owner's projects (it makes five).
import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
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

/** F2: the address names the centred project (replaced, not pushed). */
async function expectAddress(page: Page, path: string, project: string, view?: string) {
  await expect
    .poll(() => {
      const url = new URL(page.url())
      return [url.pathname, url.searchParams.get('project'), url.searchParams.get('view')]
    })
    .toEqual([path, project, view ?? null])
}

/** Screenshots show the cards as a visitor sees them, without a keyboard focus ring (F3). */
async function blur(page: Page) {
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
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
  const spanish = async () => {
    if (es) await client.getByTestId('locale-es').click()
  }
  await spanish()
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
  expect(new URL(client.url()).pathname, 'no project opened').toBe(five)
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAddress(client, five, ids[2]!)
  // F1: every card shown is opaque; a side card is dimmed by a dark layer (about 30 % at ±1, 55 % at
  // ±2), and a nearer card covers a further one where they overlap.
  for (const [n, dim] of [
    [2, '0'],
    [1, '0.3'],
    [3, '0.3'],
    [0, '0.55'],
    [4, '0.55'],
  ] as const) {
    const item = client.getByTestId(`carousel-item-${ids[n]}`)
    expect(await item.evaluate((el) => getComputedStyle(el).opacity), `card ${n + 1} opaque`).toBe(
      '1',
    )
    expect(
      await client
        .getByTestId(`public-card-${ids[n]}`)
        .evaluate((el) => getComputedStyle(el, '::after').opacity),
      `card ${n + 1} dark layer`,
    ).toBe(dim)
  }
  // Where two cards overlap on screen, the nearer one is on top: the centre over ±1 (desktop and
  // phone), ±1 over ±2 (desktop; on a phone ±2 is off screen).
  const onTop = async (nearer: number, further: number) => {
    const a = (await client.getByTestId(`public-card-${ids[nearer]}`).boundingBox())!
    const b = (await client.getByTestId(`public-card-${ids[further]}`).boundingBox())!
    const left = Math.max(a.x, b.x, 0)
    const right = Math.min(a.x + a.width, b.x + b.width, client.viewportSize()!.width)
    expect(
      right - left,
      `cards ${nearer + 1} and ${further + 1} overlap on screen`,
    ).toBeGreaterThan(4)
    return client.evaluate(
      ([x, y]) =>
        document.elementFromPoint(x!, y!)?.closest('[data-card]')?.getAttribute('data-test'),
      [(left + right) / 2, a.y + a.height / 2],
    )
  }
  expect(await onTop(2, 1), 'the centre card covers card 2').toBe(`public-card-${ids[2]}`)
  if (!phone) expect(await onTop(1, 0), 'card 2 covers card 1').toBe(`public-card-${ids[1]}`)
  await expectAccessibleCarousel(client)
  await blur(client)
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
  await blur(client)
  await shot(client, info, 'c3-03-carousel-last')

  // A side card's click brings it to the centre and does not open it.
  await client.getByTestId(`public-card-${ids[3]}`).click()
  await expectCentre(carousel, 3, 5, titles[3]!, es)
  expect(new URL(client.url()).pathname, 'no project opened').toBe(five)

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
  expect(new URL(client.url()).pathname, 'no project opened').toBe(five)
  await expect(client.getByTestId('public-one-pager')).toHaveCount(0)

  // The centre card opens its project; Back to the showcase.
  await client.getByTestId(`public-card-${ids[4]}`).click()
  await expect(client.getByTestId('public-one-pager')).toContainText(titles[4]!)
  await client.getByTestId('public-back').click()
  // F2: Back opens the carousel on the project just left; so does a reload.
  await expect(carousel).toBeVisible()
  await expectCentre(carousel, 4, 5, titles[4]!, es)
  await expectAddress(client, five, ids[4]!)
  await client.getByTestId('carousel-prev').click()
  await expectCentre(carousel, 3, 5, titles[3]!, es)
  await client.reload()
  // The public pages do not keep the visitor's language across a reload (not CH-003's).
  await spanish()
  await expectCentre(carousel, 3, 5, titles[3]!, es)
  // An id that is not in the showcase opens the first project.
  await client.goto(`${five}?project=not-a-project`)
  // The public pages do not keep the visitor's language across a reload (not CH-003's).
  await spanish()
  await expectCentre(carousel, 0, 5, titles[0]!, es)
  await client.goto(`${five}?project=${ids[3]}`)
  // The public pages do not keep the visitor's language across a reload (not CH-003's).
  await spanish()
  await expectCentre(carousel, 3, 5, titles[3]!, es)

  // Show all: the grid, every project at once; kept in the address, replaced (not a new entry).
  const entries = await client.evaluate(() => history.length)
  await client.getByTestId('public-view-all').click()
  await expectAddress(client, five, ids[3]!, 'all')
  await expect(client.getByTestId('public-view-all')).toHaveAttribute('aria-pressed', 'true')
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
  await expect(carousel).toHaveCount(0)
  expect(await client.evaluate(() => history.length)).toBe(entries)
  expect(await noHorizontalScroll(client)).toBe(true)
  await expectAccessible(client)
  await shot(client, info, 'c3-04-show-all')
  await client.reload()
  // The public pages do not keep the visitor's language across a reload (not CH-003's).
  await spanish()
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
  // Back to the carousel, on the same project; from a project opened in Show all, Back returns there.
  await client.getByTestId(`public-card-${ids[1]}`).click()
  await expect(client.getByTestId('public-one-pager')).toContainText(titles[1]!)
  await client.getByTestId('public-back').click()
  await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
  await client.getByTestId('public-view-carousel').click()
  await expectAddress(client, five, ids[3]!)
  await expectCentre(carousel, 3, 5, titles[3]!, es)

  // Pedram's look L1: a landscape card, its photo 16:9 across the full width; the small cards 16:9.
  const centreCard = client.getByTestId(`public-card-${ids[3]}`)
  const photo = (await centreCard.locator('.ccard__cover').boundingBox())!
  const cardBox = (await centreCard.boundingBox())!
  expect(photo.width / photo.height, 'the photo is 16:9').toBeCloseTo(16 / 9, 1)
  expect(cardBox.width - photo.width, 'the photo spans the card (inside its border)').toBeLessThan(
    3,
  )
  const thumb = (await client.getByTestId(`carousel-thumb-${ids[0]}`).boundingBox())!
  expect(thumb.width / thumb.height, 'the small cards are 16:9').toBeCloseTo(16 / 9, 1)
  expect(thumb.height).toBeGreaterThanOrEqual(44)
  // The photo is the cover's hero (the large, uncropped variant) as the public API gives it, not the
  // card crop.
  const token = five.split('/').pop()!
  const covers = await client.evaluate(async (t) => {
    const r = await fetch(`/api/v1/public/showcase/${t}`, {
      headers: { Accept: 'application/json' },
    })
    const body = (await r.json()) as {
      data: { projects: { id: string; cover: { card: string; hero: string } | null }[] }
    }
    return body.data.projects
  }, token)
  const third = covers.find((c) => c.id === ids[2])!.cover!
  expect(third.hero).not.toBe(third.card)
  const shown = await client
    .getByTestId(`public-card-${ids[2]}`)
    .locator('.ccard__cover')
    .evaluate((el) => getComputedStyle(el).getPropertyValue('--pm-cover'))
  expect(shown).toContain(third.hero)

  // Pedram's look L2 (desktop): at 1280 by 720 the title, the whole centre card, the small cards and
  // "n of m" are on screen with the page not scrolled; from 1440 by 900 the card is full size (420).
  if (!phone) {
    const standard = client.viewportSize()!
    await client.setViewportSize({ width: 1280, height: 720 })
    await client.goto(`${five}?project=${ids[2]}`)
    // The public pages do not keep the visitor's language across a reload (not CH-003's).
    await spanish()
    await expectCentre(carousel, 2, 5, titles[2]!, es)
    expect(await client.evaluate(() => window.scrollY), 'not scrolled').toBe(0)
    const fits = async (what: string, target: Locator) => {
      const box = (await target.boundingBox())!
      expect(box.y, `${what}: top on screen`).toBeGreaterThanOrEqual(0)
      expect(box.y + box.height, `${what}: bottom on screen at 720`).toBeLessThanOrEqual(720)
    }
    await fits('the title', client.getByRole('heading', { level: 1 }))
    await fits('the centre card', client.getByTestId(`public-card-${ids[2]}`))
    await fits('the small cards', client.getByTestId('carousel-thumbs'))
    await fits('n of m', client.getByTestId('carousel-status'))
    const dir = process.env.PRODMEE_E2E_SHOTS
    if (dir) {
      mkdirSync(dir, { recursive: true })
      await blur(client)
      // The window as the visitor sees it (not the full page).
      await client.screenshot({ path: join(dir, 'desktop-en-c3-06-carousel-1280x720.png') })
    }
    await client.setViewportSize({ width: 1440, height: 900 })
    await expect
      .poll(async () => (await client.getByTestId(`public-card-${ids[2]}`).boundingBox())!.width)
      .toBeCloseTo(420, 0)
    if (dir) await client.screenshot({ path: join(dir, 'desktop-en-c3-07-carousel-1440x900.png') })
    await client.setViewportSize(standard)
  }

  // One project: a single centred card; no switch, no arrows, no small cards.
  await client.goto(one)
  // The public pages do not keep the visitor's language across a reload (not CH-003's).
  await spanish()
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
