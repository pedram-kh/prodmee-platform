// P1-04 (D8, D10): edit the whole profile; upload a real photo through the browser straight to
// SeaweedFS; see it on the profile and in the sidebar; the served image is WebP without EXIF; an
// SVG and an oversized file are refused; a server field error shows under its field.
import {
  FIXTURES,
  expect,
  expectAccessible,
  expectOneRowHeader,
  guard,
  imageFacts,
  openSidebar,
  readRun,
  shot,
  test,
} from './support'

test('profile: edit everything, upload a photo, see it on the profile and in the sidebar', async ({
  page,
}, info) => {
  const project = info.project.name
  const es = String(info.project.metadata.locale) === 'es'
  const owner = readRun().owners[project]!
  const checks = guard(page)

  await page.goto('/profile')
  await expect(page.getByTestId('profile-name')).toHaveText(owner.name)
  if (project === 'phone') await expectOneRowHeader(page)
  await page.getByTestId('profile-edit').click()
  await expect(page.getByTestId('profile-form')).toBeVisible()

  // A refused file never reaches the API: an SVG, then a file over 8 MB.
  await page.getByTestId('image-input').setInputFiles({
    name: 'logo.svg',
    mimeType: 'image/svg+xml',
    buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>'),
  })
  await expect(page.getByTestId('image-error')).toHaveText(
    es ? 'Este tipo de archivo no está permitido.' : 'This file type is not allowed.',
  )
  await page.getByTestId('image-input').setInputFiles({
    name: 'huge.jpg',
    mimeType: 'image/jpeg',
    buffer: Buffer.alloc(8 * 1024 * 1024 + 1, 1),
  })
  await expect(page.getByTestId('image-error')).toHaveText(
    es ? 'El archivo supera 8 MB.' : 'The file is larger than 8 MB.',
  )

  // A real JPEG with EXIF GPS: uploaded to storage, processed by the worker.
  await page.getByTestId('image-input').setInputFiles(`${FIXTURES}photo-exif.jpg`)
  const formPhoto = page.getByTestId('profile-form').getByTestId('avatar-photo')
  await expect(formPhoto).toBeVisible({ timeout: 30_000 })
  const facts = await imageFacts(page, formPhoto)
  expect(facts).toEqual({ webp: true, exif: false, type: 'image/webp' })

  // Every field.
  await page.getByTestId('profile-headline-input').fill('Producer, Madrid and Mexico City')
  await page.getByTestId('profile-bio-input').fill('Twenty years in co-productions.')
  await page.getByTestId('profile-role-0').fill('Producer')
  await page.getByTestId('profile-add-role').click()
  await page.getByTestId('profile-role-1').fill('Line producer')
  await page.getByTestId('profile-add-location').click()
  await page.getByTestId('profile-country-0').selectOption('ES')
  await page.getByTestId('profile-city-0').fill('Madrid')
  await page.getByTestId('profile-add-language').click()
  await page.getByTestId('profile-language-0').selectOption('es')
  await page.getByTestId('profile-add-language').click()
  await page.getByTestId('profile-language-1').selectOption('en')
  await page.getByTestId('chips-input').fill('Co-production')
  await page.getByTestId('chips-input').press('Enter')
  await page
    .getByTestId('profile-availability-input')
    .fill(es ? 'Disponible en agosto' : 'Available in August')
  await page.getByTestId('profile-link-vimeo').fill('https://vimeo.com/ana')
  await page.getByTestId('profile-add-credit').click()
  await page.getByTestId('profile-credit-title-0').fill('Sin Permiso')
  await page.getByTestId('profile-credit-role-0').fill('Producer')
  await page.getByTestId('profile-credit-year-0').fill('2024')

  // A server field error appears under its field (D9), in the account's language.
  await page.getByTestId('profile-link-imdb').fill('http://www.imdb.com/name/nm1/')
  await page.getByTestId('profile-save').click()
  await expect(
    page.getByText(
      es ? /debe ser un enlace https de imdb\.com/ : /must be an https link on imdb\.com/,
    ),
  ).toBeVisible()
  await expect(page.getByTestId('profile-link-imdb')).toHaveAttribute('aria-invalid', 'true')
  await expectAccessible(page)
  await shot(page, info, '14-profile-edit')

  await page.getByTestId('profile-link-imdb').fill('https://www.imdb.com/name/nm1/')
  await page.getByTestId('profile-save').click()
  await expect(page.getByTestId('toast')).toContainText(es ? 'Perfil guardado' : 'Profile saved')
  await expect(page.getByTestId('profile-view')).toBeVisible()
  await expect(page.getByTestId('profile-subline')).toContainText(
    'Producer, Line producer · Madrid',
  )
  await expect(page.getByTestId('profile-credits')).toContainText('Sin Permiso')
  await expect(page.getByTestId('profile-view').getByTestId('avatar-photo')).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '15-profile')

  // The photo in the sidebar user row (on phones, inside the drawer).
  await openSidebar(page)
  await expect(page.getByTestId('user-menu').getByTestId('avatar-photo')).toBeVisible()
  await checks.assertClean()
})
