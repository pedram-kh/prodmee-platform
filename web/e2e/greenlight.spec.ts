// P3 A8: the greenlight pipeline end to end. The owner starts it on the project's Greenlight tab,
// fills the intake form and names the approvers; the approvers vote at Initial review and Gut-check
// (one "Not approved", then Reconsider); the four quadrants are scored (a file attached) and the
// three-person committee signs off; the check-list is answered and sent; the committee greenlights
// it 2–1. Mia, on the committee but not on the project, sees the pipeline on its own page and gets
// a 404 on the project (C1); the external on the project never sees the tab. Desktop in English,
// phone in Spanish. People other than the owner act through the API with their own sign-in.
// P3 walk: quadrants are scored per person (D1–D5: the owner's score is listed by name); approve
// and advance are Success buttons, "no" reads "Don't approve" (F2, F3); "Send" stays disabled with
// the items left until the 22 are answered (F6); the board card shows the greenlight pill (F7).
import type { APIRequestContext, Locator, Page } from '@playwright/test'

import {
  artisan,
  codeFrom,
  expect,
  expectAccessible,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  test,
  waitForMail,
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

/**
 * A bearer token for another person, by email code through the API (the same two requests the
 * sign-in page sends). P1-01's per-IP code limit is waited out once, as signInByCode does.
 */
async function tokenFor(request: APIRequestContext, email: string): Promise<string> {
  let since = Date.now()
  let asked = await request.post('/api/v1/auth/login-code', { data: { email } })
  if (asked.status() === 429) {
    const wait = Number(asked.headers()['retry-after'] ?? '60') + 1
    test.info().setTimeout(test.info().timeout + (wait + 10) * 1000)
    await new Promise((resolve) => setTimeout(resolve, wait * 1000))
    since = Date.now()
    asked = await request.post('/api/v1/auth/login-code', { data: { email } })
  }
  expect(asked.status(), `code request for ${email}`).toBe(202)
  const mail = await waitForMail(email, since, (s) => /sign-in code|código de acceso/i.test(s))
  const signedIn = await request.post('/api/v1/auth/login', {
    data: { email, code: codeFrom(mail.text) },
  })
  expect(signedIn.status(), `sign-in of ${email}`).toBe(200)
  return ((await signedIn.json()) as { data: { token: string } }).data.token
}

/** The API as another person (their token), in the company. */
function as(request: APIRequestContext, token: string, company: string) {
  return async (method: string, path: string, body?: unknown): Promise<number> => {
    const response = await request.fetch(`/api/v1${path}`, {
      method,
      headers: {
        Authorization: `Bearer ${token}`,
        'X-Company': company,
        Accept: 'application/json',
      },
      data: body,
    })
    return response.status()
  }
}

async function intoAcme(page: Page, es: boolean): Promise<void> {
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
}

test('greenlight: from intake to greenlit, a "Not approved" and Reconsider, the pipeline-only page, no tab for an external', async ({
  page,
  browser,
}, info) => {
  test.setTimeout(300_000)
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const owner = run.owners[project]!
  const { member: mia, external: gus } = run.people![project]!
  const checks = guard(page)
  const L = (en: string, sp: string) => (es ? sp : en)

  // Setup through the real API and commands: a third member (Leo), the committee of three (the
  // owner, Mia and Leo), a project with the external on it.
  await intoAcme(page, es)
  const company = (await page.evaluate(() => localStorage.getItem('prodmee.company')))!
  const leo = { email: `leo-${project}-${run.id}@example.test`, name: 'Leo Lara' }
  artisan('user:create', `--email=${leo.email}`, `--name=${leo.name}`, `--locale=${locale}`)
  artisan('company:add-member', `--company=${company}`, `--email=${leo.email}`, '--role=member')
  const members = (
    (await api(page, 'GET', '/company/members?limit=100')).data as {
      data: { id: string; user: { id: string; email: string } }[]
    }
  ).data
  const of = (email: string) => members.find((m) => m.user.email === email)!
  for (const email of [owner.email, mia.email, leo.email])
    expect(
      (await api(page, 'POST', '/greenlight/committee', { userId: of(email).user.id })).status,
    ).toBe(204)
  const title = `Greenlight ${project} ${run.id}`
  const created = await api(page, 'POST', '/projects', { title, format: { code: 'film' } })
  expect(created.status).toBe(201)
  const id = (created.data as { data: { id: string } }).data.id
  expect(
    (await api(page, 'POST', `/projects/${id}/people`, { membershipId: of(gus.email).id })).status,
  ).toBeLessThan(300)

  const leoToken = await tokenFor(page.request, leo.email)
  const asLeo = as(page.request, leoToken, company)

  // CH-007 F6: desktop, in the header tools; phones, in the header card beside the stage pill, so
  // the top bar keeps the page title readable beside its four icon tools (TD-073; a fifth tool
  // squeezed the title to one letter, found in CH-007's screenshots).
  const expectGreenlightPlaced = async (button: Locator): Promise<void> => {
    const phone = info.project.name === 'phone'
    await expect(page.getByTestId('project-hero').locator(button)).toHaveCount(phone ? 1 : 0)
    const title = (await page.locator('.pm-page-header__title').boundingBox())!
    expect(title.width, 'the top bar keeps room for the page title').toBeGreaterThanOrEqual(
      phone ? 40 : 200,
    )
  }
  // CH-007 F6: the project page's Greenlight button shows the status as a pill-button to the
  // pipeline page; checked on the project page, then back on the pipeline page.
  let pillShot = false
  const expectButtonStatus = async (word: string): Promise<void> => {
    await page.goto(`/projects/${id}`)
    const pill = page.getByTestId('project-greenlight')
    // The status pill, its status in its name too; on phones in the header card (TD-073).
    // CH-009 F10: the pill names itself ("Greenlight · In progress"); the word once when it is the
    // prefix (Spanish "Luz verde").
    const prefix = L('Greenlight', 'Luz verde')
    await expect(pill.getByTestId('project-greenlight-status')).toHaveText(
      word === prefix ? word : `${prefix} · ${word}`,
    )
    await expect(pill).toHaveAccessibleName(new RegExp(`: ${word}\\.`))
    await expectGreenlightPlaced(pill)
    await expectEditHeight(pill)
    if (!pillShot) {
      await shot(page, info, 'ch11-greenlight-pill-height')
      pillShot = true
    }
    await expect(pill).toHaveAttribute('href', `/greenlight/${id}`)
    await pill.click()
    await expect(page).toHaveURL(new RegExp(`/greenlight/${id}$`))
    await expect(page.getByTestId('gl-pipeline')).toBeVisible()
    await expect(page.getByTestId('gl-page-open-project')).toBeVisible()
    // The pipeline page never scrolls sideways, its header included (phone: icons only).
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
      'the pipeline page does not scroll sideways',
    ).toBe(true)
  }
  // CH-007 F6: no Greenlight tab; "Start greenlight" in the project page's header tools. Nothing
  // starts until it is pressed; then the pipeline opens on its own page.
  await page.goto(`/projects/${id}`)
  await expect(page.getByTestId('tab-overview')).toBeVisible()
  await expect(page.getByTestId('tab-greenlight')).toHaveCount(0)
  const start = page.getByTestId('project-greenlight-start')
  await expect(start).toHaveText(L('Start greenlight', 'Iniciar luz verde'))
  await expectGreenlightPlaced(start)
  expect(
    ((await api(page, 'GET', `/projects/${id}/greenlight`)).data as { data: { pipeline: unknown } })
      .data.pipeline,
  ).toBeNull()
  await expectAccessible(page)
  await shot(page, info, 'ch7-project-greenlight-start')
  // CH-011 X6: the button is as tall as Edit (desktop: in the top bar; phone: in the header card).
  const expectEditHeight = async (button: Locator): Promise<void> => {
    const own = (await button.boundingBox())!
    const edit = (await page.getByTestId('project-edit').boundingBox())!
    expect(
      Math.abs(own.height - edit.height),
      'the greenlight button is as tall as Edit',
    ).toBeLessThanOrEqual(1)
  }
  await expectEditHeight(start)
  await shot(page, info, 'ch11-greenlight-start-height')
  const pipelineOf = async (): Promise<unknown> =>
    ((await api(page, 'GET', `/projects/${id}/greenlight`)).data as { data: { pipeline: unknown } })
      .data.pipeline
  // CH-011 X8a: "Start greenlight" asks first; Cancel creates nothing.
  await start.click()
  const asked = page.getByRole('alertdialog').or(page.getByRole('dialog'))
  await expect(asked).toContainText(
    L('Start the greenlight process for', 'Iniciar el proceso de luz verde para'),
  )
  await shot(page, info, 'ch11-greenlight-confirm')
  await page.getByTestId('confirm-cancel').click()
  await expect(page).toHaveURL(new RegExp(`/projects/${id}$`))
  expect(await pipelineOf()).toBeNull()
  await start.click()
  await page.getByTestId('confirm-ok').click()
  await expect(page).toHaveURL(new RegExp(`/greenlight/${id}$`))
  await expect(page.getByTestId('gl-step-submission')).toHaveAttribute('data-state', 'current')
  // CH-011 X8b: an owner may cancel it while nothing is entered; it is removed, and can start again.
  const cancel = page.getByTestId('gl-cancel')
  await expect(cancel).toBeVisible()
  await shot(page, info, 'ch11-greenlight-cancel')
  await cancel.click()
  await page.getByTestId('confirm-ok').click()
  await expect(page).toHaveURL(new RegExp(`/projects/${id}$`))
  expect(await pipelineOf()).toBeNull()
  await start.click()
  await page.getByTestId('confirm-ok').click()
  await expect(page).toHaveURL(new RegExp(`/greenlight/${id}$`))
  await expect(page.getByTestId('gl-step-submission')).toHaveAttribute('data-state', 'current')
  // The pipeline page never scrolls sideways (the phone's dialogs are laid out from its width).
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
    'the pipeline page does not scroll sideways',
  ).toBe(true)
  await expectButtonStatus(L('In progress', 'En curso'))

  // The intake form: the six required fields (the production company is offered from the company).
  await page.getByTestId('gl-open-intake').click()
  const intake = page.getByRole('dialog')
  await expect(intake.getByTestId('gl-intake-dialog')).toBeVisible()
  await expect(intake.getByTestId('gl-intake-prodco')).toHaveValue('Acme Films')
  // The form never scrolls sideways (phone: full-screen).
  expect(await intake.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true)
  await expectAccessible(page)
  await shot(page, info, 'p3-02-intake')
  for (const [key, value] of [
    ['producers', 'Ana García'],
    ['director', 'Lucía Paz'],
    ['writers', 'Tomás Vidal'],
    ['genre', 'Drama'],
    ['budget', '$2.5M'],
  ] as const)
    await intake.getByTestId(`gl-intake-${key}`).fill(value)
  await intake.getByTestId('gl-provided-script').click()
  await intake.getByTestId('gl-intake-save').click()
  await expect(intake).toHaveCount(0)
  await expect(page.getByTestId('gl-intake-progress')).toHaveText(
    L('6 of 6 required fields', '6 de 6 campos obligatorios'),
  )

  // Approvers: the owner for Initial review, Leo for Gut-check; then Intake complete.
  await page.getByTestId('gl-approver-add-initial').selectOption({ label: owner.name })
  await expect(page.getByTestId('gl-approvers-initial').getByTestId('gl-approver')).toHaveText(
    owner.name,
  )
  await page.getByTestId('gl-approver-add-gutcheck').selectOption({ label: leo.name })
  await expect(page.getByTestId('gl-approvers-gutcheck').getByTestId('gl-approver')).toHaveText(
    leo.name,
  )
  // Walk F2: approve-and-advance is a Success button ("Share with client" stays the one primary).
  await expect(page.getByTestId('gl-submit')).toHaveClass(/pm-button--success/)
  await page.getByTestId('gl-submit').click()
  await expect(page.getByTestId('gl-step-initial')).toHaveAttribute('data-state', 'current')

  // Initial review: the owner likes it (the only approver): Gut-check opens. Walk F3, F4: "no"
  // reads "Don't approve"; the block counts who voted.
  await expect(page.getByTestId('gl-vote-yes')).toHaveText(L('Like it', 'Me gusta'))
  await expect(page.getByTestId('gl-vote-no')).toHaveText(L("Don't approve", 'No aprobar'))
  await expect(page.getByTestId('gl-vote-no')).toHaveClass(/pm-button--danger/)
  await expect(page.getByTestId('gl-vote-initial').locator('.glv__head')).toHaveText(
    L('Approvers · 0 of 1 voted', 'Aprobadores · 0 de 1 votaron'),
  )
  await expectAccessible(page)
  await page.getByTestId('gl-vote-yes').click()
  await expect(page.getByTestId('gl-step-gutcheck')).toHaveAttribute('data-state', 'current')

  // Gut-check: Leo passes it: not approved here; the owner reconsiders, Leo signs off.
  expect(
    await asLeo('PUT', `/projects/${id}/greenlight/votes/gutcheck`, { round: 1, value: 'no' }),
  ).toBe(200)
  await page.reload()
  await expect(page.getByTestId('gl-status')).toHaveText(L('Not approved', 'No aprobado'))
  await expectButtonStatus(L('Not approved', 'No aprobado'))
  await expect(page.getByTestId('gl-step-gutcheck')).toHaveAttribute('data-state', 'passed')
  await expect(page.getByTestId('gl-passed-here')).toContainText(
    L('Not approved here · 0–1', 'No aprobado aquí · 0–1'),
  )
  await expectAccessible(page)
  await shot(page, info, 'p3-03-not-approved')
  await page.getByTestId('gl-reconsider').click()
  await page.getByTestId('confirm-ok').click()
  await expect(page.getByTestId('gl-step-gutcheck')).toHaveAttribute('data-state', 'current')
  await expect(page.getByTestId('gl-header')).toContainText(L('Round 2', 'Ronda 2'))
  expect(
    await asLeo('PUT', `/projects/${id}/greenlight/votes/gutcheck`, { round: 2, value: 'yes' }),
  ).toBe(200)
  await page.reload()
  await expect(page.getByTestId('gl-step-quadrant')).toHaveAttribute('data-state', 'current')

  // Four quadrants, scored per person: the vote is shut until each has a score; the owner's own
  // score is listed by name with the count; a file on Creative.
  await expect(page.getByTestId('gl-vote-locked')).toBeVisible()
  for (const q of ['creative', 'finance', 'production', 'business']) {
    const card = page.getByTestId(`gl-quadrant-${q}`)
    const value = q === 'finance' ? 'ok' : 'strong'
    await card.getByTestId(`gl-score-${value}`).click()
    await expect(card.getByTestId(`gl-score-${value}`)).toHaveAttribute('aria-pressed', 'true')
  }
  const creativeScore = page.getByTestId('gl-quadrant-creative').getByTestId('gl-quadrant-score')
  await expect(creativeScore).toHaveCount(1)
  await expect(creativeScore).toContainText(owner.name)
  await expect(creativeScore.getByTestId('gl-quadrant-score-pill')).toHaveText(
    L('Strong', 'Fuerte'),
  )
  await expect(page.getByTestId('gl-quadrant-finance').getByTestId('gl-quadrant-tally')).toHaveText(
    L('1 OK', '1 Correcto'),
  )
  await expect(page.getByTestId('gl-vote-locked')).toHaveCount(0)
  await page
    .getByTestId('gl-quadrant-creative')
    .getByTestId('gl-quadrant-attach')
    .setInputFiles(`${DOCUMENTS}one-pager.pdf`)
  await expect(
    page.getByTestId('gl-quadrant-creative').getByTestId('gl-quadrant-file-open'),
  ).toHaveText('one-pager.pdf', { timeout: 60_000 })
  await expectAccessible(page)
  await shot(page, info, 'p3-04-quadrants')
  await page.getByTestId('gl-vote-yes').click()
  await expect(page.getByTestId('gl-my-vote')).toBeVisible()
  expect(
    await asLeo('PUT', `/projects/${id}/greenlight/votes/quadrant`, { round: 1, value: 'yes' }),
  ).toBe(200)

  // Mia: on the committee, not on the project. The Greenlight page shows her vote is waiting; the
  // pipeline-only page shows title, format and genre and the pipeline; the project is a 404.
  const miaToken = await tokenFor(page.request, mia.email)
  const miaContext = await secondPerson(browser, info)
  await miaContext.addInitScript(
    ([token, companyId]) => {
      localStorage.setItem('prodmee.token', token)
      localStorage.setItem('prodmee.company', companyId)
    },
    [miaToken, company] as const,
  )
  const hers = await miaContext.newPage()
  const herChecks = guard(hers)
  await hers.goto('/')
  await openSidebar(hers)
  // CH-007 F4: Slate, then its Greenlight tab.
  await hers.getByTestId('nav-slate').click()
  await hers.getByTestId('slate-tab-greenlight').click()
  await expect(hers).toHaveURL(/\/greenlight$/)
  await expect(hers.getByTestId('slate-tab-greenlight')).toHaveAttribute('aria-current', 'page')
  const row = hers.getByTestId(`gl-row-${id}`)
  await expect(row.getByTestId('gl-row-waiting')).toHaveText(
    L('Waiting for your vote', 'Espera tu voto'),
  )
  await expectAccessible(hers)
  await shot(hers, info, 'p3-05-list')
  await row.getByTestId('gl-row-open').click()
  await expect(hers).toHaveURL(new RegExp(`/greenlight/${id}$`))
  await expect(hers.getByRole('heading', { level: 1 })).toHaveText(title)
  await expect(hers.getByTestId('gl-page-facts')).toHaveText(L('Film', 'Película'))
  await expect(hers.getByTestId('gl-page-open-project')).toHaveCount(0)
  await expect(hers.getByTestId('gl-step-quadrant')).toHaveAttribute('data-state', 'current')
  await expect(hers.getByTestId('gl-quadrant-attach')).toHaveCount(0)
  // A committee member scores too (her own score and note), but attaches nothing.
  await expect(hers.getByTestId('gl-quadrant-mine')).toHaveCount(4)
  await expect(
    hers.getByTestId('gl-quadrant-creative').getByTestId('gl-quadrant-score'),
  ).toContainText(owner.name)
  await expectAccessible(hers)
  await shot(hers, info, 'p3-06-pipeline-page')
  // Walk F2: her vote is a Success button there too.
  await expect(hers.getByTestId('gl-vote-yes')).toHaveClass(/pm-button--success/)
  await expect(hers.getByTestId('gl-vote-no')).toHaveText(L("Don't approve", 'No aprobar'))
  await hers.getByTestId('gl-vote-yes').click()
  await expect(hers.getByTestId('gl-step-ready')).toHaveAttribute('data-state', 'current')
  await hers.goto(`/projects/${id}`)
  await expect(hers.getByTestId('project-missing')).toBeVisible()
  await herChecks.assertClean()

  // Ready: 21 items through the API, the 22nd in the check-list dialog (flagged); send it.
  for (let n = 1; n <= 21; n++)
    expect(
      (
        await api(page, 'PUT', `/projects/${id}/greenlight/checklist/${n}`, {
          received: 'yes',
          result: 'pass',
        })
      ).status,
    ).toBe(200)
  await page.reload()
  await expect(page.getByTestId('gl-step-ready')).toHaveAttribute('data-state', 'current')
  // Walk F6: "Send" is shown, disabled, with the items left beside it.
  await expect(page.getByTestId('gl-send')).toBeDisabled()
  await expect(page.getByTestId('gl-send-left')).toHaveText(
    L('1 item left to answer', 'Falta 1 punto por responder'),
  )
  await page.getByTestId('gl-open-checklist').click()
  const list = page.getByRole('dialog')
  const last = list.getByTestId('gl-check-22')
  expect(await list.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true)
  await expect(list.getByTestId('gl-checklist-send')).toBeDisabled()
  await expect(list.getByTestId('gl-checklist-send-left')).toHaveText(
    L('1 item left to answer', 'Falta 1 punto por responder'),
  )
  // Walk F5: the note is a multi-line field that grows with its text.
  const note = last.getByTestId('gl-check-note')
  const before = (await note.boundingBox())!.height
  await note.fill('Letter signed\nCopy in the data room\nOriginal with legal')
  expect((await note.boundingBox())!.height).toBeGreaterThan(before)
  await last.getByTestId('gl-received-yes').click()
  await expect(last.getByTestId('gl-received-yes')).toHaveAttribute('aria-pressed', 'true')
  await last.getByTestId('gl-result-flag').click()
  await expect(list.getByTestId('gl-checklist-summary')).toHaveText(
    L('22 of 22 answered · 1 flagged', '22 de 22 respondidos · 1 señalados'),
  )
  await expect(list.getByTestId('gl-checklist-send')).toBeEnabled()
  await expect(list.getByTestId('gl-checklist-send-left')).toHaveCount(0)
  await expectAccessible(page)
  await shot(page, info, 'p3-07-checklist')
  await list.getByTestId('gl-checklist-close').click()
  await expect(list).toHaveCount(0)
  await expect(page.getByTestId('gl-send-left')).toHaveCount(0)
  await expect(page.getByTestId('gl-send')).toBeEnabled()
  await page.getByTestId('gl-send').click()
  await expect(page.getByTestId('gl-step-committee')).toHaveAttribute('data-state', 'current')
  await expect(page.getByTestId('gl-dossier')).toContainText(L('1 flagged', '1 señalados'))

  // The committee: the owner approves (through Sícala, Part B: a card the owner confirms), Leo passes,
  // Mia approves: greenlit 2–1.
  if (await page.getByTestId('menu-button').isVisible()) await page.keyboard.press('Escape')
  const panel = page.getByTestId('sicala-panel')
  if (!(await panel.isVisible())) await page.getByTestId('sicala-launcher').click()
  await expect(panel).toBeVisible()
  await panel
    .getByTestId('sicala-input')
    .fill(`Vote yes on the greenlight of ${id} at committee round 1`)
  await expect(panel.getByTestId('sicala-send')).toBeEnabled()
  await panel.getByTestId('sicala-input').press('Enter')
  const card = panel.getByTestId('proposal-cast_greenlight_vote').last()
  await expect(card.getByTestId('proposal-stage')).toContainText(
    L('Greenlight committee', 'Comité de luz verde'),
  )
  await expect(card.getByTestId('proposal-vote')).toContainText(L('Yes', 'Sí'))
  await expectAccessible(page)
  await shot(page, info, 'p3-09-sicala-vote-card')
  await card.getByTestId('proposal-confirm').click()
  await expect(card.getByTestId('proposal-outcome')).toHaveText(L('Done', 'Hecho'))
  await panel.getByTestId('sicala-close').click()
  await expect(panel).toBeHidden()
  await page.reload()
  await expect(page.getByTestId('gl-my-vote')).toBeVisible()
  expect(
    await asLeo('PUT', `/projects/${id}/greenlight/votes/committee`, { round: 1, value: 'no' }),
  ).toBe(200)
  const asMia = as(page.request, miaToken, company)
  expect(
    await asMia('PUT', `/projects/${id}/greenlight/votes/committee`, { round: 1, value: 'yes' }),
  ).toBe(200)
  await page.reload()
  await expect(page.getByTestId('gl-greenlit')).toHaveText(L('Greenlit · 2–1', 'Luz verde · 2–1'))
  await expectButtonStatus(L('Greenlit', 'Luz verde'))
  await expect(page.getByTestId('gl-log-final')).toBeVisible()
  await expect(page.getByTestId('gl-reopen')).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, 'p3-08-greenlit')
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)

  // Walk F7: the board card shows the greenlight status as a pill, sized to its word.
  await page.goto('/slate')
  const boardCard = page.locator('[data-project]', { hasText: title })
  await expect(boardCard.getByTestId('card-greenlight')).toContainText(L('Greenlit', 'Luz verde'))
  const pillBox = (await boardCard.getByTestId('card-greenlight').boundingBox())!
  const cardBox = (await boardCard.boundingBox())!
  expect(pillBox.width).toBeLessThan(cardBox.width * 0.8)
  await checks.assertClean()

  // The external on the project: no Greenlight tab, no Greenlight page, and the pipeline is a 404.
  const gusToken = await tokenFor(page.request, gus.email)
  const gusContext = await secondPerson(browser, info)
  await gusContext.addInitScript(
    ([token, companyId]) => {
      localStorage.setItem('prodmee.token', token)
      localStorage.setItem('prodmee.company', companyId)
    },
    [gusToken, company] as const,
  )
  const his = await gusContext.newPage()
  const hisChecks = guard(his)
  await his.goto(`/projects/${id}`)
  await expect(his.getByTestId('tab-overview')).toBeVisible()
  await expect(his.getByTestId('tab-greenlight')).toHaveCount(0)
  await expect(his.getByTestId('project-greenlight')).toHaveCount(0)
  await openSidebar(his)
  // CH-007 F4: an external's Slate opens the List; no Greenlight tab for them.
  await expect(his.getByTestId('nav-slate')).toHaveAttribute('href', '/projects')
  await his.getByTestId('nav-slate').click()
  await expect(his.getByTestId('slate-tab-list')).toHaveAttribute('aria-current', 'page')
  await expect(his.getByTestId('slate-tab-greenlight')).toHaveCount(0)
  expect(await as(page.request, gusToken, company)('GET', `/projects/${id}/greenlight`)).toBe(404)
  await hisChecks.assertClean()
  await miaContext.close()
  await gusContext.close()
})
