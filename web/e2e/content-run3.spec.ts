// P4 run 3: Sícala in both doors, the run 2 walk fixes (V1–V3) and content lists (V4), end to end.
// A platform admin (one per project, in its language) adds a format under Admin → Content lists; a
// writer uses it for a story; the admin hides it: it is no longer offered for a new story but stays,
// named, on the story that has it. The producer (Acme Films' owner) asks Sícala in the company door
// to find the story, request its materials and make an offer (each a card confirmed); the offer form
// lays Exclusive and Window on one line on desktop and stacks them on a phone (V2). The writer grants
// the request with the green Grant (V1), then asks the writer's own Sícala (the Content door) to read
// the stories, tighten a logline (a card) and open the offer with the counter filled; Accept is green
// (V1). Desktop in English, phone in Spanish; every page checked with axe.
import type { Locator, Page } from '@playwright/test'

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
  totp,
} from './support'

/** A call to the API with this browser's own sign-in and company (setup and checks only). */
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

/** Opens Sícala and returns it with a send() that waits for the answer to start. */
async function openSicala(page: Page) {
  if (await page.getByTestId('menu-button').isVisible()) await page.keyboard.press('Escape')
  const panel = page.getByTestId('sicala-panel')
  if (!(await panel.isVisible())) await page.getByTestId('sicala-launcher').click()
  await expect(panel).toBeVisible()
  const input = panel.getByTestId('sicala-input')
  const send = async (text: string): Promise<string> => {
    await input.fill(text)
    await expect(panel.getByTestId('sicala-send')).toBeEnabled()
    const posted = page.waitForResponse(
      (r) =>
        r.request().method() === 'POST' &&
        /\/sicala\/conversations\/[^/]+\/messages$/.test(new URL(r.url()).pathname),
    )
    await input.press('Enter')
    const answer = await posted
    expect(answer.status()).toBe(200)
    return new URL(answer.url()).pathname
  }
  return { panel, send }
}

async function confirmCard(card: Locator, es: boolean): Promise<void> {
  await card.getByTestId('proposal-confirm').click()
  await expect(card.getByTestId('proposal-outcome')).toHaveText(es ? 'Hecho' : 'Done')
}

async function closeSicala(page: Page): Promise<void> {
  const panel = page.getByTestId('sicala-panel')
  if (await panel.isVisible()) await page.keyboard.press('Escape')
  await expect(panel).toBeHidden()
}

test('P4 run 3: content lists, Sícala in the company door and the writer’s door, V1 green buttons, V2 offer row', async ({
  page,
  browser,
}, info) => {
  test.setTimeout(300_000)
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const phone = project !== 'desktop'
  const L = (en: string, sp: string) => (es ? sp : en)
  const adminEmail = `lists-admin-${project}-${run.id}@example.test`
  const email = `r3-writer-${project}-${run.id}@example.test`
  const penName = `R3 pen ${project} ${run.id}`
  const title = `Frontier ${project} ${run.id}`
  const formatEn = `Podcast ${project} ${run.id}`
  const formatEs = `Pódcast ${project} ${run.id}`

  artisan('cache:clear')

  // 1. V4: a platform admin in this project's language enrols, opens Admin → Content lists (after
  // Stories in the left menu) and adds a format with both names.
  artisan(
    'user:create',
    `--email=${adminEmail}`,
    `--name=Lists admin ${project}`,
    `--locale=${locale}`,
    '--platform-admin',
  )
  const adminContext = await secondPerson(browser, info)
  const admin = await adminContext.newPage()
  const adminChecks = guard(admin)
  await admin.goto('/')
  await signInByCode(admin, adminEmail, locale)
  await expect(admin.getByTestId('greeting')).toBeVisible()
  await openSidebar(admin)
  // P4 walk fixes Z1: Admin is one item that expands its seven sections (sidebar and phone drawer).
  const adminToggle = admin.getByTestId('nav-admin')
  await expect(adminToggle).toHaveAttribute('aria-expanded', 'false')
  await adminToggle.click()
  await expect(adminToggle).toHaveAttribute('aria-expanded', 'true')
  // Open, the chevron points down: its turn (150 ms) ends at no rotation, read in the browser (the
  // shot waits for it, or it would catch the turn half way).
  await expect
    .poll(() =>
      adminToggle.getByTestId('nav-group-chevron').evaluate((el) => getComputedStyle(el).transform),
    )
    .toMatch(/^(none|matrix\(1, 0, 0, 1, 0, 0\))$/)
  await shot(admin, info, 'z1-admin-menu')
  const adminItems = admin.getByTestId('nav-admin-items').getByRole('link')
  await expect(adminItems).toHaveCount(7)
  await expect(adminItems.nth(5)).toHaveAttribute('data-test', 'nav-admin-stories')
  await expect(adminItems.nth(6)).toHaveAttribute('data-test', 'nav-admin-content-lists')
  await admin.getByTestId('nav-admin-content-lists').click()
  await expect(admin).toHaveURL(/\/admin\/content-lists$/)
  const key = (await admin.getByTestId('second-factor-key').textContent())!.trim()
  await admin.getByTestId('second-factor-code').fill(totp(key))
  await admin.getByTestId('second-factor-confirm').click()
  await admin.getByTestId('recovery-saved').click()
  const formats = admin.getByTestId('admin-list-format')
  await expect(formats.getByTestId('admin-list-row-format-series')).toBeVisible()
  await expect(admin.getByTestId('admin-list-genre')).toBeVisible()
  await admin.getByTestId('admin-list-add-format').click()
  await admin.getByTestId('admin-list-name-en').fill(formatEn)
  await admin.getByTestId('admin-list-name-es').fill(formatEs)
  await expectAccessible(admin)
  await admin.getByTestId('admin-list-save').click()
  const added = formats.locator('tbody tr', { hasText: formatEn })
  await expect(added).toContainText(formatEs)
  const code = (await added.getAttribute('data-test'))!.replace('admin-list-row-format-', '')
  await expectAccessible(admin)
  await shot(admin, info, 'p4r3-content-lists')

  // 2. A writer chooses it for a new story (the editor offers it), then publishes the story.
  artisan('user:create', `--email=${email}`, `--name=Writer R3 ${project}`, `--locale=${locale}`)
  artisan('writer:create', `--email=${email}`, `--pen-name=${penName}`)
  const writerContext = await secondPerson(browser, info)
  const writer = await writerContext.newPage()
  const writerChecks = guard(writer)
  await writer.goto('/')
  await signInByCode(writer, email, locale)
  await expect(writer).toHaveURL(/\/write$/)
  await writer.goto('/write/new')
  await expect(writer.getByTestId('story-format').locator(`option[value="${code}"]`)).toHaveText(
    es ? formatEs : formatEn,
  )
  // P4 walk fixes Z2: the materials upload is there on a new story. Without a title, choosing a file
  // marks the title and saves nothing (the address stays /write/new). The title path is the writer
  // e2e's (content-writer.spec.ts).
  const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname
  await writer
    .getByTestId('story-materials')
    .getByTestId('material-upload')
    .setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(writer.getByTestId('story-form')).toContainText(
    L(
      'Add a title to save the draft before adding materials.',
      'Añade un título para guardar el borrador antes de añadir materiales.',
    ),
  )
  await expect(writer).toHaveURL(/\/write\/new$/)
  await expect(writer.getByTestId('materials-empty')).toBeVisible()
  await shot(writer, info, 'z2-new-story-materials')
  const made = await api(writer, 'POST', '/me/stories', {
    title,
    format: code,
    genre: 'drama',
    language: 'es',
    logline: 'Two sisters run a border town.',
    productionStage: 'packaged',
  })
  expect(made.status).toBe(201)
  const storyId = (made.data as { data: { id: string } }).data.id
  // A material, so access can be requested (new materials are Gated).
  await writer.goto(`/write/stories/${storyId}/edit`)
  const materials = writer.getByTestId('story-materials')
  await materials.getByTestId('material-upload').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(materials.getByTestId('material-open')).toBeVisible({ timeout: 30_000 })
  expect((await api(writer, 'POST', `/me/stories/${storyId}/publish`)).status).toBe(200)

  // 3. The admin hides the format: not offered for a new story, still shown on the story using it
  // (and still chosen in its editor).
  await added.getByTestId('admin-list-hide').click()
  await expect(added.getByTestId('admin-list-hidden')).toBeVisible()
  await expect(added).toContainText(L('In use', 'En uso'))
  await adminChecks.assertClean()
  await adminContext.close()
  await writer.goto('/write/new')
  await expect(writer.getByTestId('story-format').locator(`option[value="${code}"]`)).toHaveCount(0)
  await writer.goto(`/write/stories/${storyId}/edit`)
  await expect(writer.getByTestId('story-format')).toHaveValue(code)
  await writer.goto(`/write/stories/${storyId}`)
  await expect(writer.locator('.wstory__line')).toContainText(es ? formatEs : formatEn)

  // 4. The producer (Acme Films' owner): Sícala finds the story, requests its
  // materials and makes an offer, each a card to confirm (the request's card carries the note).
  const producerChecks = guard(page)
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: L('Acme Films · Owner', 'Acme Films · Propietario') })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  // 4. V2: the offer form on the story page, before any offer from Acme. Exclusive and Window (months) share a row on desktop,
  // their controls aligned; on a phone they stack. (Nothing is sent: Sícala makes the offer below.)
  await page.goto(`/content/stories/${storyId}`)
  // Walk fixes Z3: one request for every gated material, under the list; the row shows Gated.
  await expect(page.getByTestId('material-request')).toHaveText(
    L('Request access to gated materials', 'Solicitar acceso a los materiales restringidos'),
  )
  await expect(page.getByTestId('producer-material').getByTestId('material-gated')).toBeVisible()
  await shot(page, info, 'z3-request-access')
  await page.getByTestId('story-make-offer').click()
  await expect(page.getByTestId('offer-form')).toBeVisible()
  const exclusive = (await page.getByTestId('offer-exclusive').boundingBox())!
  const months = (await page.getByTestId('offer-months').boundingBox())!
  if (phone) {
    expect(months.y).toBeGreaterThan(exclusive.y + exclusive.height)
  } else {
    expect(Math.abs(months.y - exclusive.y)).toBeLessThanOrEqual(1)
    expect(Math.abs(months.height - exclusive.height)).toBeLessThanOrEqual(1)
    expect(months.x).toBeGreaterThan(exclusive.x + exclusive.width)
  }
  await expectAccessible(page)
  await shot(page, info, 'p4r3-offer-form')
  await page.keyboard.press('Escape')

  // 5. In the company door, Sícala finds the story, requests its materials and makes an offer,
  // each a card to confirm (the request's card carries the confidentiality note).
  await page.goto('/content')
  await expect(page.getByTestId('discover-search')).toBeVisible()
  const producer = await openSicala(page)
  expect(await producer.send(`Find stories called ${title}`)).toMatch(
    /^\/api\/v1\/company\/sicala\//,
  )
  await expect(producer.panel.getByTestId('sicala-reply').last()).toContainText(
    'One published story matches.',
  )
  await producer.send(`Ask for the materials of ${storyId}`)
  const access = producer.panel.getByTestId('proposal-content_request_access').last()
  await expect(access.getByTestId('proposal-story')).toHaveText(title)
  await expect(access.getByTestId('proposal-confidentiality')).not.toBeEmpty()
  await expectAccessible(page)
  await shot(page, info, 'p4r3-sicala-company')
  await confirmCard(access, es)
  await producer.send(`Make an option offer on ${storyId}`)
  const offerCard = producer.panel.getByTestId('proposal-content_make_offer').last()
  await expect(offerCard.getByTestId('proposal-terms.Option fee')).toHaveText('$6,000')
  await confirmCard(offerCard, es)
  await closeSicala(page)

  // 6. V1: the writer grants the request with the green Grant (confirmed).
  await writer.goto(`/write/stories/${storyId}`)
  const request = writer.getByTestId('access-request').filter({ hasText: 'Acme Films' })
  await expect(request).toHaveAttribute('data-status', 'pending')
  const grant = request.getByTestId('access-grant')
  await expect(grant).toHaveClass(/pm-button--success/)
  await expectAccessible(writer)
  await shot(writer, info, 'p4r3-grant')
  await grant.click()
  await writer.getByTestId('confirm-ok').click()
  await expect(request).toHaveAttribute('data-status', 'granted')

  // 7. The writer's own Sícala (the Content door): its own routes, the writer's stories only.
  await writer.goto('/write')
  const mine = await openSicala(writer)
  // Walk fixes Z5: the writer's suggestions and subtitle, none of the company's.
  await expect(mine.panel.getByTestId('sicala-example-0')).toHaveText(
    L('What offers do I have?', '¿Qué ofertas tengo?'),
  )
  await expect(mine.panel.getByTestId('sicala-subtitle')).toHaveText(
    L('AI · Stories · Offers · Ask', 'IA · Historias · Ofertas · Preguntar'),
  )
  await expect(
    mine.panel.getByText(L('Who is on my team?', '¿Quién está en mi equipo?')),
  ).toHaveCount(0)
  await shot(writer, info, 'z5-sicala-writer')
  expect(await mine.send('Read my stories')).toMatch(/^\/api\/v1\/me\/content\/sicala\//)
  await expect(mine.panel.getByTestId('sicala-reply').last()).toContainText(
    'You have one published story',
  )
  await mine.send(`Tighten the logline of ${storyId}`)
  const edit = mine.panel.getByTestId('proposal-content_propose_story_edit').last()
  await expect(edit.getByTestId('proposal-logline')).toHaveText(
    'Two sisters run a border town. → Two sisters hold a border town together.',
  )
  await expectAccessible(writer)
  await shot(writer, info, 'p4r3-sicala-content')
  // Walk fixes Z6: proof of the logline card, old → new (the same card, kept under its Z6 name).
  await edit.scrollIntoViewIfNeeded()
  await shot(writer, info, 'z6-sicala-logline')
  await confirmCard(edit, es)
  const story = await api(writer, 'GET', `/me/stories/${storyId}`)
  expect((story.data as { data: { logline: string } }).data.logline).toBe(
    'Two sisters hold a border town together.',
  )

  // 8. Sícala opens the offer with the counter filled; the writer reviews it (nothing is sent).
  const offers = await api(writer, 'GET', '/me/offers')
  const offerId = (offers.data as { data: { id: string; storyTitle?: string }[] }).data[0]!.id
  await mine.send(`Counter the offer ${offerId}`)
  await mine.panel.getByTestId('sicala-open-write-offer').last().click()
  await expect(writer).toHaveURL(new RegExp(`/write/offers/${offerId}\\?`))
  await expect(writer.getByTestId('answer-form')).toBeVisible()
  await expect(writer.getByTestId('term-value').first()).toHaveValue('$9,000')
  await expect(writer.getByTestId('answer-note')).toHaveValue('Could the fee be higher?')
  await closeSicala(writer)

  // 9. V1: Accept is green (Counter secondary, Decline ghost): the room without the form.
  await writer.goto(`/write/offers/${offerId}`)
  const accept = writer.getByTestId('offer-accept')
  await expect(accept).toHaveClass(/pm-button--success/)
  await expect(writer.getByTestId('offer-counter')).toHaveClass(/pm-button--secondary/)
  await expectAccessible(writer)
  await shot(writer, info, 'p4r3-accept')

  await writerChecks.assertClean()
  await producerChecks.assertClean()
  await writerContext.close()
})
