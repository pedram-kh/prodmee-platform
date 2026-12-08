// P4 run 2 (access and deals): the deal end to end. A writer (made by the operator commands) has a
// published story with a gated material. Producer A (Acme Films' owner) finds it on Discover (W1:
// "Back to Content" keeps the search and filters; W2: Clear and "N shown"), requests access with
// the confidentiality note; the writer grants it; A opens the gated material. A makes an exclusive
// offer; producer B (Gamma Pictures' owner) makes another. The writer counters A; A revises; the
// writer accepts. B's offer shows Paused; A's deal room shows Deal active, and Open project lands on
// the Slate project. Desktop in English, phone in Spanish; the pages checked with axe.
import type { Page } from '@playwright/test'

import {
  artisan,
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

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname

/** A call to the API with this browser's own sign-in and company (setup only). */
async function api(
  page: Page,
  method: string,
  path: string,
  body?: unknown,
): Promise<{ status: number; data: unknown }> {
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
      return { status: response.status, data: text ? JSON.parse(text) : null }
    },
    { method, path, body },
  )
}

test('content deals: request and grant access, offers from two companies, a counter, a revision, an accept; the other offer pauses; the deal opens its project', async ({
  page,
  browser,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const L = (en: string, sp: string) => (es ? sp : en)
  const email = `deal-writer-${project}-${run.id}@example.test`
  const penName = `Deal pen ${project} ${run.id}`
  const title = `Accord ${project} ${run.id}`
  const gamma = run.partners![project]!

  // The suite asks for many codes a minute from one IP (P1-01's limit); start from zero.
  artisan('cache:clear')
  // 1. Setup by the operator commands and the writer's own API: an account with the writer
  // persona, a story, one material through the editor (new materials are Gated), published.
  artisan('user:create', `--email=${email}`, `--name=Writer ${project}`, `--locale=${locale}`)
  artisan('writer:create', `--email=${email}`, `--pen-name=${penName}`)
  const writerContext = await secondPerson(browser, info)
  const writer = await writerContext.newPage()
  const writerChecks = guard(writer)
  await writer.goto('/')
  await signInByCode(writer, email, locale)
  await expect(writer).toHaveURL(/\/write$/)
  const made = await api(writer, 'POST', '/me/stories', {
    title,
    format: 'series',
    genre: 'drama',
    language: 'es',
    logline: 'Two sisters run a border town.',
    productionStage: 'packaged',
  })
  expect(made.status).toBe(201)
  const storyId = (made.data as { data: { id: string } }).data.id
  await writer.goto(`/write/stories/${storyId}/edit`)
  const materials = writer.getByTestId('story-materials')
  await materials.getByTestId('material-upload').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(materials.getByTestId('material-open')).toBeVisible({ timeout: 30_000 })
  expect((await api(writer, 'POST', `/me/stories/${storyId}/publish`)).status).toBe(200)

  // 2. Producer A finds it on Discover. W1: the search and a filter go into the address, the story
  // carries them, and Back to Content returns to them. W2: "N shown", and Clear resets everything.
  const producerChecks = guard(page)
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: L('Acme Films · Owner', 'Acme Films · Propietario') })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  if (!(await page.getByTestId('nav-content').isVisible())) await openSidebar(page)
  await page.getByTestId('nav-content').click()
  await expect(page).toHaveURL(/\/content$/)
  await page.getByTestId('discover-search').fill(title)
  await page.getByTestId('discover-format').selectOption('series')
  await expect(page.getByTestId('story-card')).toHaveCount(1)
  await expect(page.getByTestId('discover-filters-shown')).toHaveText(L('1 shown', '1 visible'))
  await expect(page).toHaveURL(/\/content\?q=.+&format=series$/)
  await page.getByTestId('story-card').getByRole('link').click()
  await expect(page).toHaveURL(new RegExp(`/content/stories/${storyId}\\?q=.+&format=series$`))
  await expect(page.getByTestId('story-back')).toBeVisible()
  await shot(page, info, 'p4r2-back')
  await page.getByTestId('story-back').click()
  await expect(page).toHaveURL(/\/content\?q=.+&format=series$/)
  await expect(page.getByTestId('discover-search')).toHaveValue(title)
  await expect(page.getByTestId('discover-format')).toHaveValue('series')
  await page.getByTestId('discover-filters-clear').click()
  await expect(page).toHaveURL(/\/content$/)
  await expect(page.getByTestId('discover-search')).toHaveValue('')
  await expect(page.getByTestId('discover-format')).toHaveValue('')
  await expect(page.getByTestId('discover-filters-shown')).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'p4r2-discover-clear')

  // 3. A requests access to the gated material: the note must be ticked first.
  await page.goto(`/content/stories/${storyId}`)
  const gatedRow = page.getByTestId('producer-material')
  await expect(gatedRow).toHaveCount(1)
  // Walk fixes Z3 (Pedram 2026-12-08): one request for every gated material, under the list.
  await page.getByTestId('material-request').click()
  const send = page.getByTestId('request-send')
  await expect(send).toBeDisabled()
  await expectAccessible(page)
  await page.getByTestId('request-dialog').getByRole('checkbox').check()
  await send.click()
  await expect(page.getByTestId('material-requested')).toBeVisible()
  await expect(gatedRow.getByTestId('material-gated')).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'p4r2-producer-story')

  // 4. The writer grants it (confirmed) on the story's page.
  await writer.goto(`/write/stories/${storyId}`)
  const request = writer.getByTestId('access-request').filter({ hasText: 'Acme Films' })
  await expect(request).toHaveAttribute('data-status', 'pending')
  await expectAccessible(writer)
  await request.getByTestId('access-grant').click()
  await writer.getByTestId('confirm-ok').click()
  await expect(request).toHaveAttribute('data-status', 'granted')
  await expect(request.getByTestId('access-revoke')).toBeVisible()
  await expect(writer.getByTestId('story-interest')).toContainText('1')
  await expectAccessible(writer)
  await shot(writer, info, 'p4r2-writer-requests')

  // 5. A opens the gated material (a fresh 60-second link, in a new tab).
  await page.reload()
  await expect(gatedRow.getByTestId('material-visibility-badge')).toHaveText(
    L('Unlocked', 'Desbloqueado'),
  )
  const linkAnswer = page.waitForResponse((r) =>
    /\/content\/stories\/[0-9a-f-]+\/documents\/[0-9a-f-]+\/link/.test(r.url()),
  )
  const popup = page.waitForEvent('popup')
  await gatedRow.getByTestId('material-open').click()
  expect((await linkAnswer).status()).toBe(200)
  await (await popup).close()

  // 6. A (the owner) makes an exclusive option offer; the deal room opens.
  await page.getByTestId('story-make-offer').click()
  await expect(page.getByTestId('offer-form')).toBeVisible()
  await page.getByTestId('deal-type-option').click()
  await page.getByTestId('offer-exclusive').selectOption('yes')
  await page.getByTestId('offer-months').fill('12')
  await page.getByTestId('term-label').first().fill(L('Option fee', 'Precio de la opción'))
  await page.getByTestId('term-value').first().fill('$6,000')
  await page.getByTestId('offer-note').fill(L('We love it.', 'Nos encanta.'))
  await expectAccessible(page)
  await shot(page, info, 'p4r2-make-offer')
  await page.getByTestId('offer-send').click()
  await expect(page).toHaveURL(/\/content\/offers\/[0-9a-f-]{36}$/)
  const roomUrl = page.url()
  await expect(page.getByTestId('deal-pill')).toHaveText(
    L('Awaiting writer', 'Esperando al guionista'),
  )
  await expect(page.getByTestId('deal-exclusive')).toBeVisible()

  // 7. Producer B (Gamma Pictures' owner) makes another offer (through the API, as B).
  const gammaContext = await secondPerson(browser, info)
  const b = await gammaContext.newPage()
  const bChecks = guard(b)
  await b.goto('/')
  await signInByCode(b, gamma.email, gamma.locale)
  await expect(b.getByTestId('home-company')).toContainText('Gamma Pictures')
  const other = await api(b, 'POST', `/content/stories/${storyId}/offers`, {
    dealType: 'shopping',
    exclusive: false,
    termMonths: 6,
    terms: [{ label: 'Fee', value: '$1,000' }],
  })
  expect(other.status).toBe(201)

  // 8. The writer's Offers: both, A's needing a reply; the writer counters A.
  await writer.goto('/write/offers')
  const rows = writer.getByTestId('offer-row')
  await expect(rows).toHaveCount(2)
  const fromA = rows.filter({ hasText: 'Acme Films' })
  await expect(fromA).toHaveAttribute('data-status', 'awaiting_writer')
  await expect(fromA.getByTestId('offer-pill')).toHaveText(
    L('Needs your reply', 'Espera tu respuesta'),
  )
  await expectAccessible(writer)
  await shot(writer, info, 'p4r2-writer-offers')
  await fromA.click()
  await expect(writer.getByTestId('offer-exclusive')).toBeVisible()
  await expect(writer.getByTestId('offer-accept-banner')).toBeVisible()
  await expectAccessible(writer)
  await shot(writer, info, 'p4r2-offer-room')
  await writer.getByTestId('offer-counter').click()
  await writer.getByTestId('term-value').first().fill('$9,000')
  await writer.getByTestId('answer-note').fill(L('A little more?', '¿Un poco más?'))
  await writer.getByTestId('answer-send').click()
  await expect(writer.getByTestId('offer-pill')).toHaveText(
    L('Awaiting producer', 'Esperando al productor'),
  )
  const writerRoomUrl = writer.url()

  // 9. A answers the counter with a revised offer, starting from the counter's terms.
  await page.goto(roomUrl)
  await expect(page.getByTestId('deal-pill')).toHaveText(
    L('Counter received', 'Contraoferta recibida'),
  )
  await page.getByTestId('deal-respond').click()
  await expect(page.getByTestId('term-value').first()).toHaveValue('$9,000')
  await page.getByTestId('term-value').first().fill('$8,000')
  await page.getByTestId('answer-note').fill(L('Meet in the middle.', 'A medio camino.'))
  await expectAccessible(page)
  await page.getByTestId('answer-send').click()
  await expect(page.getByTestId('deal-pill')).toHaveText(
    L('Awaiting writer', 'Esperando al guionista'),
  )
  await expect(page.getByTestId('thread-message')).toHaveCount(3)
  await expectAccessible(page)
  await shot(page, info, 'p4r2-deal-room')

  // 10. The writer accepts (confirmed).
  await writer.goto(writerRoomUrl)
  await writer.getByTestId('offer-accept').click()
  await writer.getByTestId('confirm-ok').click()
  await expect(writer.getByTestId('offer-pill')).toHaveText(L('Accepted', 'Aceptada'))
  await expect(writer.getByTestId('offer-actions')).toHaveCount(0)

  // 11. B's offer is paused (the exclusive deal), shown on B's My offers.
  await b.goto('/content?tab=offers')
  const bRow = b.getByTestId('offer-row').filter({ hasText: title })
  await expect(bRow).toHaveAttribute('data-status', 'frozen')
  await expect(bRow.getByTestId('offer-pill')).toHaveText(L('Paused', 'En pausa'))
  await expectAccessible(b)
  // Walk fixes Z6 (Pedram 2026-12-08): proof of run 3's V3 wording. The story page, for the company
  // whose offer is paused, says only what exists (no "reopens if the option lapses").
  await b.goto(`/content/stories/${storyId}`)
  const pausedNote = b.getByTestId('story-locked')
  await expect(pausedNote).toHaveText(
    L(
      'This story is under option with another producer. An offer on it stays paused while the story is under option; the company can withdraw it.',
      'Esta historia está en opción con otro productor. Una oferta sobre ella queda en pausa mientras la historia esté en opción; la empresa puede retirarla.',
    ),
  )
  await expect(b.getByText(/reopens|reabre/i)).toHaveCount(0)
  await expectAccessible(b)
  await shot(b, info, 'z6-paused-note')

  // 12. A's deal room: Deal active; Open project lands on the Slate project.
  await page.goto(roomUrl)
  await expect(page.getByTestId('deal-pill')).toHaveText(L('Deal active', 'Acuerdo activo'))
  await expect(page.getByTestId('deal-accepted')).toBeVisible()
  await page.getByTestId('deal-open-project').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(title)

  await writerChecks.assertClean()
  await producerChecks.assertClean()
  await bChecks.assertClean()
  await writerContext.close()
  await gammaContext.close()
})
