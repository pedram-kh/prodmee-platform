// CH-012: the flag that hides the content marketplace (H1–H4; P1 = C). With `content.enabled` off, the
// producer (Acme Films' owner) has no Content item and its addresses lead home; a person who is only a
// writer sees one plain page, "The Content door is not available yet", with sign out; the sign-in page
// offers no sign-up. On again, both are back as they were. Desktop in English, phone in Spanish; every
// page checked with axe. The flag is turned on again whatever happens (the other specs need it).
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

test('content off: no Content for the producer, one plain page for a writer; on again, both are back', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale ?? 'en')
  const es = locale === 'es'
  const email = `writer-flag-${project}-${run.id}@example.test`
  artisan('user:create', `--email=${email}`, `--name=Writer Flag ${project}`, `--locale=${locale}`)
  artisan('writer:create', `--email=${email}`, `--pen-name=Pluma ${project}`)

  const checks = guard(page)
  // The owner has two companies: choose Acme Films, and see its Content item while the flag is on.
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  if (!(await page.getByTestId('nav-content').isVisible())) await openSidebar(page)
  await expect(page.getByTestId('nav-content')).toBeVisible()

  artisan('feature:set', 'content.enabled', 'off')
  try {
    // The producer: no Content item; its address leads home (the API answers 404 too).
    await page.goto('/')
    await expect(page.getByTestId('home-company')).toContainText('Acme Films')
    await openSidebar(page)
    await expect(page.getByTestId('nav-home')).toBeVisible()
    await expect(page.getByTestId('nav-content')).toHaveCount(0)
    await expect(page.getByTestId('door-switcher')).toHaveCount(0)
    await expectAccessible(page)
    await shot(page, info, 'ch012-producer-menu-off')
    await page.goto('/content')
    await expect(page).toHaveURL(/\/$/)
    const discover = await page.evaluate(async () => {
      const r = await fetch('/api/v1/content/stories', {
        headers: {
          Authorization: `Bearer ${localStorage.getItem('prodmee.token')}`,
          'X-Company': localStorage.getItem('prodmee.company') ?? '',
          Accept: 'application/json',
        },
      })
      return r.status
    })
    expect(discover, 'Discover on the server while off').toBe(404)

    // A writer-only person: one plain page, with sign out. The sign-in page offers no sign-up.
    const context = await secondPerson(browser, info)
    const writer = await context.newPage()
    const writerChecks = guard(writer)
    // With sign-up itself open, the sign-in page still has no sign-up link while content is off.
    artisan('feature:set', 'signup.open', 'on')
    await writer.goto('/login')
    await expect(writer.getByTestId('email-step')).toBeVisible()
    await expect(writer.getByTestId('signup-link')).toHaveCount(0)
    artisan('feature:set', 'signup.open', 'off')
    await signInByCode(writer, email, locale)
    await expect(writer.getByTestId('content-unavailable')).toBeVisible()
    await expect(writer.getByRole('heading', { level: 1 })).toHaveText(
      es
        ? 'La puerta de Contenido aún no está disponible'
        : 'The Content door is not available yet',
    )
    await expectAccessible(writer)
    await shot(writer, info, 'ch012-writer-unavailable')
    await writer.goto('/write')
    await expect(writer.getByTestId('content-unavailable')).toBeVisible()

    // On again: the writer's door and the producer's Content are back.
    artisan('feature:set', 'content.enabled', 'on')
    await writer.goto('/')
    await expect(writer).toHaveURL(/\/write$/)
    await openSidebar(writer)
    await expect(writer.getByTestId('nav-my-content')).toBeVisible()
    await page.goto('/')
    await openSidebar(page)
    await expect(page.getByTestId('nav-content')).toBeVisible()
    await shot(page, info, 'ch012-producer-menu-on')

    await writerChecks.assertClean()
    await context.close()
    await checks.assertClean()
  } finally {
    artisan('feature:set', 'signup.open', 'off')
    artisan('feature:set', 'content.enabled', 'on')
  }
})
