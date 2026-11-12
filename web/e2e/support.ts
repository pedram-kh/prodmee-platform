// Shared end-to-end helpers: the run's accounts, Mailpit, the console/CSP/axe guard, screenshots.
import { execFileSync } from 'node:child_process'
import { mkdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import AxeBuilder from '@axe-core/playwright'
import {
  expect,
  test as base,
  type Browser,
  type BrowserContext,
  type Page,
  type TestInfo,
} from '@playwright/test'

import { API_DIR, MAILPIT, apiEnv } from './env'

export const RUN_FILE = 'e2e/.run/run.json'

export interface Run {
  id: string
  owners: Record<string, { email: string; name: string; locale: string }>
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

/** Signs in by email code through the UI (P1-01 flow), starting from the current page. */
export async function signInByCode(page: Page, email: string, locale: string): Promise<void> {
  await expect(page.getByTestId('email-step')).toBeVisible()
  if (locale === 'es') await page.getByTestId('locale-es').click()
  const since = Date.now()
  await page.getByTestId('email').fill(email)
  await page.getByTestId('send-code').click()
  await expect(page.getByTestId('code-step')).toBeVisible()
  const mail = await waitForMail(email, since, (s) => !/invit/i.test(s))
  await page.getByTestId('code').fill(codeFrom(mail.text))
  await page.getByTestId('sign-in').click()
}

export const test = base
export { expect }
