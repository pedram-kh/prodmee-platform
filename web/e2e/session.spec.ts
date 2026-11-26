// CH-002 (TD-074): only a 401 signs a person out. A sign-in check (GET /api/v1/me) that gets no
// answer, because the page was left while it was in flight (run 2026-11-25T10-14-04-530Z) or the
// network dropped, or that gets a 5xx, keeps the token: the page opens signed in and the next
// navigation checks again. Nothing here writes data.
import type { Page } from '@playwright/test'

import { expect, test } from './support'

const isMe = (url: URL | string): boolean => new URL(String(url)).pathname === '/api/v1/me'

async function storedToken(page: Page): Promise<string | null> {
  return page.evaluate(() => localStorage.getItem('prodmee.token'))
}

test('a sign-in check that does not finish keeps the person signed in (TD-074)', async ({
  page,
}) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))

  await page.goto('/')
  await expect(page.getByTestId('greeting')).toBeVisible()
  const token = await storedToken(page)
  expect(token, 'the run starts signed in').not.toBeNull()

  // 1. Leave a page while its /me is in flight: the browser cancels the request (status 0).
  let release: () => void = () => {}
  const held = new Promise<void>((resolve) => (release = resolve))
  const meSent = page.waitForRequest((r) => isMe(r.url()))
  await page.route(
    isMe,
    async (route) => {
      await held
      await route.continue().catch(() => undefined)
    },
    { times: 1 },
  )
  await page.goto('/notifications', { waitUntil: 'commit' })
  await meSent
  await page.goto('/')
  release()
  await expect(page.getByTestId('greeting')).toBeVisible()
  await expect(page).not.toHaveURL(/\/login/)
  expect(await storedToken(page), 'left mid-check: the token is kept').toBe(token)

  // 2. The check gets no answer at all (the network dropped): the page opens, still signed in.
  await page.route(isMe, (route) => route.abort('failed'), { times: 1 })
  await page.goto('/notifications')
  await expect(page).toHaveURL(/\/notifications$/)
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  expect(await storedToken(page), 'no answer: the token is kept').toBe(token)

  // 3. The API is down (503): the same.
  await page.route(isMe, (route) => route.fulfill({ status: 503, body: '' }), { times: 1 })
  await page.goto('/')
  await expect(page.getByTestId('greeting')).toBeVisible()
  await expect(page).not.toHaveURL(/\/login/)
  expect(await storedToken(page), '503: the token is kept').toBe(token)

  // 4. The next navigation checks again and loads the person (their name in the user menu).
  const meAgain = page.waitForResponse((r) => isMe(r.url()) && r.status() === 200)
  await page.goto('/notifications')
  await meAgain
  await expect(page).toHaveURL(/\/notifications$/)
  expect(await storedToken(page)).toBe(token)

  expect(errors).toEqual([])
})
