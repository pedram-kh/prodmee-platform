// Shared end-to-end helpers: the run's accounts, Mailpit, the console/CSP/axe guard, screenshots.
import { execFileSync } from 'node:child_process'
import { createHmac } from 'node:crypto'
import { mkdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import AxeBuilder from '@axe-core/playwright'
import {
  expect,
  test as base,
  type Browser,
  type BrowserContext,
  type Locator,
  type Page,
  type TestInfo,
} from '@playwright/test'

import { API_DIR, MAILPIT, apiEnv } from './env'

export const RUN_FILE = 'e2e/.run/run.json'

export interface Run {
  id: string
  owners: Record<string, { email: string; name: string; locale: string }>
  /** A platform admin with second-factor enrolment open (P1-07); desktop only. */
  admin?: { email: string; name: string; locale: string }
  /** P2-02: a member and an external of each project owner's Acme Films (company:add-member). */
  people?: Record<
    string,
    {
      member: { email: string; name: string; locale: string }
      external: { email: string; name: string; locale: string }
    }
  >
  /** P2-02 half 2 (C11): the owner of Gamma Pictures, a company with no tie to Acme, per project. */
  partners?: Record<string, { email: string; name: string; locale: string }>
}

export function readRun(): Run {
  return JSON.parse(readFileSync(RUN_FILE, 'utf8')) as Run
}

/** Runs an artisan command in the e2e environment (seed only: real commands, no SQL). */
export function artisan(...args: string[]): string {
  return execFileSync('php', ['artisan', ...args, '--no-interaction'], {
    cwd: API_DIR,
    env: { ...process.env, ...apiEnv },
    encoding: 'utf8',
  })
}

interface MailSummary {
  ID: string
  Created: string
  Subject: string
  To: { Address: string }[]
}

/** The newest mail to `to` created after `since` whose subject matches, polled (no sleeps). */
export async function waitForMail(
  to: string,
  since: number,
  subject: (s: string) => boolean,
): Promise<{ text: string; subject: string }> {
  let found: MailSummary | undefined
  await expect
    .poll(
      async () => {
        const list = (await (await fetch(`${MAILPIT}/api/v1/messages?limit=100`)).json()) as {
          messages: MailSummary[]
        }
        found = list.messages.find(
          (m) =>
            m.To.some((t) => t.Address === to) &&
            Date.parse(m.Created) >= since - 1000 &&
            subject(m.Subject),
        )
        return found !== undefined
      },
      { message: `mail to ${to}`, timeout: 20_000 },
    )
    .toBe(true)
  const full = (await (await fetch(`${MAILPIT}/api/v1/message/${found!.ID}`)).json()) as {
    Text: string
    Subject: string
  }
  return { text: full.Text, subject: full.Subject }
}

export function codeFrom(text: string): string {
  const match = text.match(/\b\d{6}\b/)
  if (!match) throw new Error('no 6-digit code in the mail')
  return match[0]
}

/**
 * Fails the test on a JavaScript error, a console error that is not a network status line, a 5xx
 * response, or any Content-Security-Policy violation (inventory I4).
 */
export function guard(page: Page): { assertClean: () => Promise<void> } {
  const problems: string[] = []
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`))
  page.on('console', (m) => {
    // 4xx answers (a refused invitation, a lost company) are part of the flows; Chromium logs them.
    if (m.type() === 'error' && !m.text().startsWith('Failed to load resource'))
      problems.push(`console: ${m.text()}`)
    // P2-02 half 2 walk: the dev server's warning for a rejected promise in a component (a request
    // that failed or was cancelled must be handled, never thrown).
    if (m.type() === 'warning' && m.text().includes('Unhandled error'))
      problems.push(`vue: ${m.text()}`)
  })
  page.on('response', (r) => {
    if (r.status() >= 500) problems.push(`${r.status()} ${r.url()}`)
  })
  void page.addInitScript(() => {
    const w = window as unknown as { __csp: string[] }
    w.__csp = []
    document.addEventListener('securitypolicyviolation', (e) =>
      w.__csp.push(`${e.violatedDirective} ${e.blockedURI}`),
    )
  })
  return {
    async assertClean() {
      const csp = await page
        .evaluate(() => (window as unknown as { __csp?: string[] }).__csp ?? [])
        .catch(() => [])
      expect([...problems, ...csp.map((c) => `CSP: ${c}`)]).toEqual([])
    },
  }
}

/**
 * The same axe run as expectAccessible (WCAG 2.1 A and AA), with one approved exception (CH-003 Q1,
 * ruled A, 2026-11-26; DESIGN-SYSTEM.md §11 "Client showcase"): colour contrast inside the dimmed
 * ±1 and ±2 side cards, aria-hidden previews whose text is at full contrast on the centre card and in
 * Show all. Every other rule, and contrast anywhere else, must pass.
 */
export async function expectAccessibleCarousel(page: Page): Promise<void> {
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze()
  const side = /^\.carousel__item--(left|right)-[12] > a\b/
  const violations = result.violations
    .map((v) => ({
      ...v,
      nodes: v.nodes.filter(
        (n) => !(v.id === 'color-contrast' && side.test(String(n.target.join(' ')))),
      ),
    }))
    .filter((v) => v.nodes.length > 0)
  expect(
    violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`),
  ).toEqual([])
}

/** WCAG 2.1 A and AA, including colour contrast, in a real browser. */
export async function expectAccessible(page: Page): Promise<void> {
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze()
  expect(
    result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`),
  ).toEqual([])
}

/** Review screenshots when PRODMEE_E2E_SHOTS names a folder; otherwise nothing. */
export async function shot(
  page: Page,
  info: TestInfo,
  name: string,
  as?: { project: string; locale: string },
): Promise<void> {
  const dir = process.env.PRODMEE_E2E_SHOTS
  if (!dir) return
  mkdirSync(dir, { recursive: true })
  const project = as?.project ?? info.project.name
  const locale = as?.locale ?? String(info.project.metadata.locale ?? 'en')
  await page.screenshot({ path: join(dir, `${project}-${locale}-${name}.png`), fullPage: true })
}

/** Like shot(), of one element only (P2-05 walk F2: a section to check at a glance). */
export async function shotOf(target: Locator, info: TestInfo, name: string): Promise<void> {
  const dir = process.env.PRODMEE_E2E_SHOTS
  if (!dir) return
  mkdirSync(dir, { recursive: true })
  const locale = String(info.project.metadata.locale ?? 'en')
  await target.screenshot({ path: join(dir, `${info.project.name}-${locale}-${name}.png`) })
}

/** On phones the sidebar is a drawer: open it when the menu button is there. */
export async function openSidebar(page: Page): Promise<void> {
  const button = page.getByTestId('menu-button')
  // Wait for the shell: either the desktop sidebar or the phone menu button.
  await expect(button.or(page.getByTestId('sidebar'))).toBeVisible()
  if (await button.isVisible()) {
    await button.click()
    await expect(page.getByTestId('drawer')).toBeVisible()
  }
}

/**
 * F2: on phones the menu button, the page title and the primary action share one row, and the
 * title does not wrap (it shortens with an ellipsis instead).
 */
export async function expectOneRowHeader(page: Page): Promise<void> {
  const title = page.getByRole('heading', { level: 1 })
  const menu = await page.getByTestId('menu-button').boundingBox()
  const titleBox = await title.boundingBox()
  const action = await page.locator('.pm-page-header__actions').boundingBox()
  expect(menu && titleBox && action, 'header parts are visible').toBeTruthy()
  const middle = (b: { y: number; height: number }) => b.y + b.height / 2
  expect(Math.abs(middle(menu!) - middle(titleBox!))).toBeLessThan(6)
  expect(Math.abs(middle(menu!) - middle(action!))).toBeLessThan(6)
  const lineHeight = await title.evaluate((el) => parseFloat(getComputedStyle(el).lineHeight))
  expect(titleBox!.height).toBeLessThan(lineHeight * 1.5)
  expect(action!.x + action!.width).toBeLessThanOrEqual((page.viewportSize()?.width ?? 375) + 0.5)
}

/**
 * F6: an open overlay (menu, dialog, toast, drawer) is drawn on an opaque surface, sits above
 * everything it covers, and does not lie over its trigger.
 * - Opaque: the overlay's computed background has alpha 1.
 * - On top: at a grid of points inside the overlay (clipped to the viewport), and at the middle
 *   of each `covers` element's overlap with it, the topmost element belongs to the overlay.
 * - Clear of the trigger: the overlay's box does not intersect the trigger's box.
 */
export async function expectOverlay(
  page: Page,
  overlay: Locator,
  options: { name: string; trigger?: Locator; covers?: Locator[] },
): Promise<void> {
  await expect(overlay, `${options.name} is open`).toBeVisible()
  // Settled (P2-04 re-walk STOP): a dialog still loading what its form needs is aria-busy.
  await expect(overlay, `${options.name} has settled`).not.toHaveAttribute('aria-busy', 'true')
  const extra: { x: number; y: number }[] = []
  const box = (await overlay.boundingBox())!
  for (const covered of options.covers ?? []) {
    const c = await covered.boundingBox()
    if (!c) continue
    const left = Math.max(box.x, c.x)
    const right = Math.min(box.x + box.width, c.x + c.width)
    const top = Math.max(box.y, c.y)
    const bottom = Math.min(box.y + box.height, c.y + c.height)
    expect(right > left && bottom > top, `${options.name} covers the element it should`).toBe(true)
    extra.push({ x: (left + right) / 2, y: (top + bottom) / 2 })
  }
  const result = await overlay.evaluate((el, points) => {
    const r = el.getBoundingClientRect()
    const vw = window.innerWidth
    const vh = window.innerHeight
    const grid = [0.1, 0.5, 0.9].flatMap((fx) => [0.1, 0.5, 0.9].map((fy) => [fx, fy]))
    const all = [
      ...grid.map(([fx, fy]) => ({ x: r.left + r.width * fx!, y: r.top + r.height * fy! })),
      ...points,
    ].map((p) => ({ x: Math.min(Math.max(p.x, 1), vw - 1), y: Math.min(Math.max(p.y, 1), vh - 1) }))
    const beneath = all
      .filter((p) => {
        const hit = document.elementFromPoint(p.x, p.y)
        return !hit || !el.contains(hit)
      })
      .map((p) => {
        const hit = document.elementFromPoint(p.x, p.y)
        return `${Math.round(p.x)},${Math.round(p.y)} → ${hit ? `${hit.tagName}.${hit.className}` : 'nothing'}`
      })
    return { background: getComputedStyle(el).backgroundColor, beneath }
  }, extra)
  const parts = /rgba?\(([^)]+)\)/
    .exec(result.background)?.[1]
    ?.split(/[\s,/]+/)
    .filter(Boolean)
  const alpha = parts && parts.length > 3 ? Number(parts[3]!.replace('%', '')) : parts ? 1 : 0
  expect(alpha, `${options.name} background is opaque (${result.background})`).toBe(1)
  expect(result.beneath, `${options.name} is on top at every point`).toEqual([])
  if (options.trigger) {
    const t = (await options.trigger.boundingBox())!
    const overlapX = Math.min(box.x + box.width, t.x + t.width) - Math.max(box.x, t.x)
    const overlapY = Math.min(box.y + box.height, t.y + t.height) - Math.max(box.y, t.y)
    expect(overlapX > 0.5 && overlapY > 0.5, `${options.name} does not cover its trigger`).toBe(
      false,
    )
  }
}

/**
 * A fresh browser context for a second person, with the project's viewport and language. The
 * empty storage state matters: newContext() inside a test inherits the project's options,
 * including the owner's saved sign-in.
 */
export async function secondPerson(browser: Browser, info: TestInfo): Promise<BrowserContext> {
  const use = info.project.use
  return browser.newContext({
    storageState: { cookies: [], origins: [] },
    viewport: use.viewport,
    isMobile: use.isMobile,
    hasTouch: use.hasTouch,
    userAgent: use.userAgent,
    locale: use.locale,
    deviceScaleFactor: use.deviceScaleFactor,
  })
}

/**
 * Signs in by email code through the UI (P1-01 flow), starting from the current page. With
 * `wrongFirst`, a wrong code is entered and refused before the right one (walk W6). Returns the
 * code used.
 */
export async function signInByCode(
  page: Page,
  email: string,
  locale: string,
  options: { wrongFirst?: boolean } = {},
): Promise<string> {
  await expect(page.getByTestId('email-step')).toBeVisible()
  if (locale === 'es') await page.getByTestId('locale-es').click()
  let since = Date.now()
  await page.getByTestId('email').fill(email)
  const codeRequest = () =>
    page.waitForResponse(
      (r) => r.url().endsWith('/api/v1/auth/login-code') && r.request().method() === 'POST',
    )
  const first = codeRequest()
  await page.getByTestId('send-code').click()
  const answer = await first
  if (answer.status() === 429) {
    // P2-02: the suite now signs in more people than P1-01's per-IP code limit allows in one
    // minute (6). The limit is the product's and stays; the run waits out the server's
    // Retry-After once and asks again. This is not a test retry: the second answer must be 202.
    const wait = Number(answer.headers()['retry-after'] ?? '60') + 1
    base.info().setTimeout(base.info().timeout + (wait + 10) * 1000)
    await page.waitForTimeout(wait * 1000)
    since = Date.now()
    const again = codeRequest()
    await page.getByTestId('send-code').click()
    expect((await again).status(), 'the code request after Retry-After').toBe(202)
  }
  await expect(page.getByTestId('code-step')).toBeVisible()
  // The sign-in code mail by its subject (EN/ES): since P1-05 the same inbox also gets notification
  // mail (for example "You were added to Acme Films").
  const mail = await waitForMail(email, since, (s) => /sign-in code|código de acceso/i.test(s))
  const code = codeFrom(mail.text)
  if (options.wrongFirst) {
    await page.getByTestId('code').fill(code === '000000' ? '111111' : '000000')
    const refused = page.waitForResponse(
      (r) => r.url().endsWith('/api/v1/auth/login') && r.request().method() === 'POST',
    )
    await page.getByTestId('sign-in').click()
    expect((await refused).status()).toBe(422)
    await expect(page.getByTestId('code-step')).toBeVisible()
  }
  await page.getByTestId('code').fill(code)
  await page.getByTestId('sign-in').click()
  return code
}

export const test = base
export { expect }

/**
 * P1-04: the bytes of an image the page shows, fetched by the page itself (as the browser would,
 * from storage), with the facts the upload pipeline promises: WebP, and no EXIF.
 */
export async function imageFacts(
  page: Page,
  img: Locator,
): Promise<{ webp: boolean; exif: boolean; type: string }> {
  const src = await img.getAttribute('src')
  expect(src, 'image src').toBeTruthy()
  return page.evaluate(async (url) => {
    const response = await fetch(url)
    const bytes = new Uint8Array(await response.arrayBuffer())
    const ascii = Array.from(bytes, (b) => String.fromCharCode(b)).join('')
    return {
      webp: ascii.startsWith('RIFF') && ascii.slice(8, 12) === 'WEBP',
      exif: ascii.includes('Exif') || ascii.includes('EXIF'),
      type: response.headers.get('content-type') ?? '',
    }
  }, src!)
}

/** A generated API test fixture (api/tests/Fixtures/images, committed with its generator). */
export const FIXTURES = new URL('../../api/tests/Fixtures/images/', import.meta.url).pathname

/**
 * The current TOTP code for a base32 secret (RFC 6238: HMAC-SHA1, 30 s, 6 digits), computed the way
 * an authenticator app does, with Node's crypto only (P1-07: the e2e enrols a real second factor).
 */
export function totp(secret: string, stepOffset = 0): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const char of secret.replace(/=+$/, '').toUpperCase()) {
    const value = alphabet.indexOf(char)
    if (value >= 0) bits += value.toString(2).padStart(5, '0')
  }
  const bytes: number[] = []
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 1000 / 30) + stepOffset))
  const hmac = createHmac('sha1', Buffer.from(bytes)).update(counter).digest()
  const offset = hmac[hmac.length - 1]! & 0x0f
  const binary = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000
  return binary.toString().padStart(6, '0')
}

/**
 * The Sícala panel over the page (CH-007 F9, replacing P1-07 P13 = B): not modal, floating over the
 * page with the overlay shadow; the page keeps its full width (it does not narrow) and stays usable
 * (desktop). On phones the panel is a full-screen overlay (expectOverlay).
 */
export async function expectFloating(page: Page, panel: Locator, main: Locator): Promise<void> {
  await expect(panel).toBeVisible()
  expect(await panel.getAttribute('aria-modal')).not.toBe('true')
  const p = (await panel.boundingBox())!
  const m = (await main.boundingBox())!
  expect(m.x + m.width > p.x + p.width / 2, 'the page runs on under the panel').toBe(true)
  const shadow = await panel.evaluate((el) => getComputedStyle(el).boxShadow)
  expect(shadow, 'the panel carries the overlay shadow').not.toBe('none')
  // Nothing outside the panel is hidden from assistive technology or made inert.
  const hidden = await main.evaluate((el) => el.closest('[aria-hidden="true"], [inert]') !== null)
  expect(hidden, 'the page under the panel is still usable').toBe(false)
}

/**
 * P2-02 half 2 walk G3, CI fix: everything on a board card stays inside its padding (nothing
 * clipped at the column's right edge), and the budget never overlaps the people: on one line with
 * them, or on its own line, right-aligned. Checked twice: with the page's own fonts, and with the
 * budget and "+N" at least 10% wider (letter spacing), so the result does not depend on the fonts a
 * machine happens to have.
 */
export async function expectCardFits(page: Page, title: string, what: string): Promise<void> {
  const card = page.locator('[data-project]', { hasText: title }).first()
  await card.scrollIntoViewIfNeeded()
  const measure = () =>
    card.evaluate((el) => {
      const link = el.querySelector<HTMLElement>('[data-test="card-link"]')!
      const box = link.getBoundingClientRect()
      const right = box.right - parseFloat(getComputedStyle(link).paddingRight)
      const left = box.left + parseFloat(getComputedStyle(link).paddingLeft)
      const out: string[] = []
      for (const child of Array.from(link.querySelectorAll<HTMLElement>('*'))) {
        const b = child.getBoundingClientRect()
        if (b.width <= 1 || child.closest('.visually-hidden')) continue
        if (b.right > right + 0.5 || b.left < left - 0.5)
          out.push(
            `${child.className}: ${b.left.toFixed(1)}–${b.right.toFixed(1)} outside ${left.toFixed(1)}–${right.toFixed(1)}`,
          )
      }
      const row = link.querySelector<HTMLElement>('[data-test="card-row"]')
      const budget = link.querySelector<HTMLElement>('[data-test="card-budget"]')
      const stack = row?.querySelector<HTMLElement>('[data-test="people-stack"]')
      if (row && row.scrollWidth > row.clientWidth + 1) out.push('the row overflows')
      if (budget && stack) {
        const a = stack.getBoundingClientRect()
        const b = budget.getBoundingClientRect()
        const sameLine = b.top < a.bottom - 0.5 && a.top < b.bottom - 0.5
        if (sameLine && b.left < a.right - 0.5) out.push('the budget overlaps the people')
        // CH-001 part 3: the budget sits in the card's inset strip, so on its own line it is
        // right-aligned to the strip's inner edge (was: the link's content edge).
        const strip =
          row!.getBoundingClientRect().right - parseFloat(getComputedStyle(row!).paddingRight)
        if (!sameLine && Math.abs(b.right - strip) > 1)
          out.push('the budget on its own line is not right-aligned')
      }
      return { out, budget: budget?.getBoundingClientRect().width ?? 0 }
    })
  const normal = await measure()
  expect(normal.out, `${what}: the card fits`).toEqual([])
  // The page's CSP refuses a <style> tag; the elements' own style (CSSOM) is allowed.
  const widen = (on: boolean) =>
    card.evaluate(
      (el, spacing) => {
        for (const t of Array.from(
          el.querySelectorAll<HTMLElement>('[data-test="card-budget"], .stack__more'),
        ))
          t.style.letterSpacing = spacing
      },
      on ? '0.25em' : '',
    )
  await widen(true)
  const wider = await measure()
  await widen(false)
  if (normal.budget > 0)
    expect(wider.budget / normal.budget, `${what}: the wider font`).toBeGreaterThanOrEqual(1.1)
  expect(wider.out, `${what}: the card fits with a wider font`).toEqual([])
}

/**
 * CH-001 part 5: the project page's sections are behind tabs. Opens one (by its address name:
 * overview, people, documents, budget, talent, prepro, production, post, delivery, distribution)
 * and waits until it is the open tab.
 */
export async function openTab(page: Page, tab: string): Promise<void> {
  const trigger = page.getByTestId(`tab-${tab}`)
  await trigger.click()
  await expect(trigger).toHaveAttribute('aria-selected', 'true')
  // The address names the tab; an address with no tab is Overview (clicking the open tab changes
  // nothing).
  await expect.poll(() => new URL(page.url()).searchParams.get('tab') ?? 'overview').toBe(tab)
}
