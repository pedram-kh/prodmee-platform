// P4 (content, run 1): the Content door end to end. A writer creates an account at /signup (while
// `signup.open` is on), names a representation on the writer profile, writes a story, uploads two
// materials (one Public, one Gated) and publishes. A producer finds it on Discover, opens the Public
// material through its short-lived link and sees the Gated one locked. On desktop, a platform admin
// unpublishes it with a reason (the writer sees the reason and cannot edit) and republishes it.
// The writer withdraws it; Discover no longer lists it. Desktop in English, phone in Spanish; every
// page checked with axe.
import { readFileSync } from 'node:fs'

import type { Page } from '@playwright/test'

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
  signInByCode,
  test,
  totp,
  waitForMail,
} from './support'

const DOCUMENTS = new URL('../../api/tests/Fixtures/documents/', import.meta.url).pathname

async function findOnDiscover(page: Page, title: string): Promise<void> {
  await page.getByTestId('discover-search').fill(title)
  await expect(page.getByTestId('story-card')).toHaveCount(1)
  await expect(page.getByTestId('story-title')).toHaveText(title)
}

test('content: a writer signs up, publishes a story with materials; a producer discovers it; Prodmee unpublishes and republishes; the writer withdraws', async ({
  page,
  browser,
}, info) => {
  test.setTimeout(240_000)
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const email = `writer-${project}-${run.id}@example.test`
  const penName = `Pen ${project} ${run.id}`
  const title = `Story ${project} ${run.id}`

  // The suite asks for many codes a minute from one IP (P1-01's limit); start from zero, as the
  // admin spec does. Sign-up is off by default everywhere; this spec opens it and closes it again.
  artisan('cache:clear')
  artisan('feature:set', 'signup.open', 'on')
  try {
    // 1. Sign up: email, the code from the mail, name and pen name; signed in on My content.
    const writerContext = await secondPerson(browser, info)
    const writer = await writerContext.newPage()
    const writerChecks = guard(writer)
    await writer.goto('/login')
    if (es) await writer.getByTestId('locale-es').click()
    await writer.getByTestId('signup-link').click()
    await expect(writer).toHaveURL(/\/signup$/)
    await expect(writer.getByTestId('signup-email-step')).toBeVisible()
    await expectAccessible(writer)
    await shot(writer, info, 'p4-signup')
    const since = Date.now()
    await writer.getByTestId('signup-email').fill(email)
    await writer.getByTestId('signup-send-code').click()
    await expect(writer.getByTestId('signup-code-step')).toBeVisible()
    const mail = await waitForMail(email, since, (s) => /sign-up code|código de registro/i.test(s))
    await writer.getByTestId('signup-code').fill(codeFrom(mail.text))
    await writer.getByTestId('signup-name').fill(`Writer ${project}`)
    await writer.getByTestId('signup-pen-name').fill(penName)
    await expectAccessible(writer)
    await writer.getByTestId('signup-create').click()
    await expect(writer).toHaveURL(/\/write$/)
    await expect(writer.getByTestId('mine-empty')).toBeVisible()
    await expectAccessible(writer)
    await shot(writer, info, 'p4-my-content')

    // 2. The writer profile: a representation the producer will see.
    await openSidebar(writer)
    await writer.getByTestId('nav-writer-profile').click()
    await expect(writer.getByTestId('writer-profile')).toBeVisible()
    await expect(writer.getByTestId('writer-pen-name')).toHaveValue(penName)
    await writer.getByTestId('writer-representation').fill('Agencia Sur')
    const profileSaved = writer.waitForResponse(
      (r) => r.url().endsWith('/api/v1/me/writer') && r.request().method() === 'PATCH',
    )
    await writer.getByTestId('writer-profile-save').click()
    expect((await profileSaved).status()).toBe(200)
    await expectAccessible(writer)

    // 3. A story: save a draft (the editor moves to the story's own address), then the materials.
    await writer.goto('/write')
    await writer.getByTestId('write-submit').click()
    await expect(writer).toHaveURL(/\/write\/new$/)
    await writer.getByTestId('story-title').fill(title)
    await writer.getByTestId('story-format').selectOption('series')
    await writer.getByTestId('story-genre').selectOption('drama')
    await writer.getByTestId('story-logline').fill('Two sisters run a border town.')
    await writer
      .getByTestId('story-concept')
      .fill('A town on the line, and a family that keeps it.')
    await writer.getByTestId('story-stage').selectOption('packaged')
    // P4 walk fixes Z2 (Pedram 2026-12-08): the upload is there on a new story; choosing a file saves
    // the draft first (the address becomes its edit page), then uploads to it.
    const materials = writer.getByTestId('story-materials')
    await expect(writer.getByTestId('materials-after-save')).toHaveCount(0)
    await materials.getByTestId('material-upload').setInputFiles(`${DOCUMENTS}one-pager.pdf`)
    await expect(writer).toHaveURL(/\/write\/stories\/[0-9a-f-]{36}\/edit$/)
    const onePager = materials
      .getByTestId('material')
      .filter({ has: writer.getByTestId('material-name').filter({ hasText: 'one-pager' }) })
    await expect(onePager.getByTestId('material-open')).toBeVisible({ timeout: 30_000 })
    await materials.getByTestId('material-upload').setInputFiles({
      name: 'pilot-script.pdf',
      mimeType: 'application/pdf',
      buffer: readFileSync(`${DOCUMENTS}one-pager.pdf`),
    })
    const script = materials
      .getByTestId('material')
      .filter({ has: writer.getByTestId('material-name').filter({ hasText: 'pilot-script' }) })
    await expect(script.getByTestId('material-open')).toBeVisible({ timeout: 30_000 })
    // New materials are Gated; the one-pager is made Public.
    const onePagerSwitch = onePager.getByTestId('material-visibility').getByRole('switch')
    await expect(onePagerSwitch).toHaveAttribute('aria-checked', 'false')
    await onePagerSwitch.click()
    await expect(onePagerSwitch).toHaveAttribute('aria-checked', 'true')
    await expect(script.getByTestId('material-visibility').getByRole('switch')).toHaveAttribute(
      'aria-checked',
      'false',
    )
    await expectAccessible(writer)
    await shot(writer, info, 'p4-editor')

    // 4. Publish: the story's page, Available.
    await writer.getByTestId('story-publish').click()
    await expect(writer).toHaveURL(/\/write\/stories\/[0-9a-f-]{36}$/)
    const storyUrl = writer.url()
    await expect(writer.getByTestId('story-status')).toHaveText(es ? 'Disponible' : 'Available')
    await expect(writer.getByTestId('story-withdraw')).toBeVisible()
    await expectAccessible(writer)
    await shot(writer, info, 'p4-writer-story')

    // 5. The producer (the project's owner) finds it on Discover.
    const producerChecks = guard(page)
    await page.goto('/')
    await openSidebar(page)
    await page
      .getByTestId('company-switcher')
      .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
    await expect(page.getByTestId('home-company')).toContainText('Acme Films')
    // On a phone, choosing a company may close the drawer; open it again if so.
    if (!(await page.getByTestId('nav-content').isVisible())) await openSidebar(page)
    await page.getByTestId('nav-content').click()
    await expect(page).toHaveURL(/\/content$/)
    await findOnDiscover(page, title)
    await expect(page.getByTestId('story-pen-name')).toHaveText(penName)
    await expectAccessible(page)
    await shot(page, info, 'p4-discover')
    await page.getByTestId('story-card').getByRole('link').click()
    // P4 run 2 W1: the story's address carries Discover's search (for "Back to Content").
    await expect(page).toHaveURL(/\/content\/stories\/[0-9a-f-]{36}\?q=/)
    await expect(page.getByTestId('story-representation')).toContainText('Agencia Sur')
    const rows = page.getByTestId('producer-material')
    await expect(rows).toHaveCount(2)
    const publicRow = rows.filter({
      has: page.getByTestId('material-name').filter({ hasText: 'one-pager' }),
    })
    const gatedRow = rows.filter({
      has: page.getByTestId('material-name').filter({ hasText: 'pilot-script' }),
    })
    // P4 run 2: a gated material can be asked for (asking is content-deal.spec.ts). Walk fixes Z3
    // (Pedram 2026-12-08): one request for every gated material, under the list; the row is Gated.
    await expect(gatedRow.getByTestId('material-gated')).toBeVisible()
    await expect(page.getByTestId('material-request')).toHaveCount(1)
    await expect(gatedRow.getByTestId('material-open')).toHaveCount(0)
    // Opened as slate-documents.spec.ts does: a 60-second inline link, in a new tab.
    const linkAnswer = page.waitForResponse((r) =>
      /\/content\/stories\/[0-9a-f-]+\/documents\/[0-9a-f-]+\/link/.test(r.url()),
    )
    const popup = page.waitForEvent('popup')
    await publicRow.getByTestId('material-open').click()
    const link = ((await (await linkAnswer).json()) as { data: { url: string } }).data.url
    expect(link).toContain('X-Amz-Expires=60')
    expect(link).toContain('response-content-disposition=inline')
    await (await popup).close()
    await expectAccessible(page)
    await shot(page, info, 'p4-producer-story')

    // 6. Desktop: a platform admin unpublishes it with a reason, then republishes it.
    if (project === 'desktop') {
      const admin = run.admin!
      // Whatever an earlier spec did with this admin's second factor, start from enrolment.
      artisan('user:second-factor', `--email=${admin.email}`, '--reset')
      const adminContext = await secondPerson(browser, info)
      const adminPage = await adminContext.newPage()
      const adminChecks = guard(adminPage)
      await adminPage.goto('/')
      await signInByCode(adminPage, admin.email, admin.locale)
      await expect(adminPage.getByTestId('user-menu')).toBeVisible()
      await adminPage.goto('/admin/stories')
      const key = (await adminPage.getByTestId('second-factor-key').textContent())!.trim()
      await adminPage.getByTestId('second-factor-code').fill(totp(key))
      await adminPage.getByTestId('second-factor-confirm').click()
      await adminPage.getByTestId('recovery-saved').click()
      await adminPage.getByTestId('admin-stories-search').fill(title)
      await adminPage.getByTestId('admin-stories-search').press('Enter')
      const row = adminPage.getByTestId('admin-stories').locator('tbody tr', { hasText: title })
      await expect(row).toHaveCount(1)
      await row.getByTestId('admin-story-unpublish').click()
      const confirmUnpublish = adminPage.getByTestId('admin-unpublish-confirm')
      await expect(confirmUnpublish).toBeDisabled()
      await adminPage.getByTestId('admin-unpublish-reason').fill('Rights unclear')
      await expectAccessible(adminPage)
      await confirmUnpublish.click()
      await expect(row.getByTestId('admin-story-reason')).toContainText('Rights unclear')
      await expect(row.getByTestId('admin-story-republish')).toBeVisible()
      await expectAccessible(adminPage)
      await shot(adminPage, info, 'p4-admin-stories', { project, locale: admin.locale })

      // The writer sees the reason and has no Edit or Publish; Discover no longer lists it.
      await writer.goto(storyUrl)
      await expect(writer.getByTestId('story-by-prodmee')).toContainText('Rights unclear')
      await expect(writer.getByTestId('story-edit')).toHaveCount(0)
      await expect(writer.getByTestId('story-publish')).toHaveCount(0)
      await expectAccessible(writer)
      await page.goto('/content')
      await page.getByTestId('discover-search').fill(title)
      await expect(page.getByTestId('discover-no-results')).toBeVisible()

      await row.getByTestId('admin-story-republish').click()
      await adminPage.getByTestId('confirm-ok').click()
      await expect(row.getByTestId('admin-story-unpublish')).toBeVisible()
      await adminChecks.assertClean()
      await adminContext.close()
      await writer.goto(storyUrl)
      await expect(writer.getByTestId('story-by-prodmee')).toHaveCount(0)
    }

    // 7. The writer withdraws it (confirmed); Discover no longer lists it.
    await writer.getByTestId('story-withdraw').click()
    await writer.getByTestId('confirm-ok').click()
    await expect(writer.getByTestId('story-status')).toHaveText(es ? 'Retirada' : 'Withdrawn')
    await expect(writer.getByTestId('story-publish')).toBeVisible()
    await page.goto('/content')
    await page.getByTestId('discover-search').fill(title)
    await expect(page.getByTestId('discover-no-results')).toBeVisible()

    await writerChecks.assertClean()
    await producerChecks.assertClean()
    await writerContext.close()
  } finally {
    artisan('feature:set', 'signup.open', 'off')
  }
})
