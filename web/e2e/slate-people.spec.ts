// P2-02 half 1 (D2–D5, D12, D13, D18): the owner puts a member and an external on a project; the
// card shows them; the people filter (AND); the member sees only that project and is told; the
// external sees it read-only, without budget, notes or comments, and nothing else; removing the
// external ends their access. Desktop in English, phone in Spanish. Every overlay opened is checked
// with expectOverlay.
import type { Page } from '@playwright/test'

import {
  expect,
  expectCardFits,
  expectAccessible,
  expectOverlay,
  guard,
  openSidebar,
  readRun,
  secondPerson,
  shot,
  signInByCode,
  test,
  openTab,
} from './support'

const cardIn = (page: Page, title: string) => page.locator('[data-project]', { hasText: title })

async function newProject(page: Page, title: string): Promise<string> {
  await page.goto('/slate')
  await page.getByTestId('new-project').click()
  await expectOverlay(page, page.getByRole('dialog'), { name: 'new project dialog' })
  await page.getByTestId('new-title').fill(title)
  await page.getByTestId('new-create').click()
  await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
  return page.url()
}

test('people on a project: a member and an external, the card, the filter, read-only for the external', async ({
  page,
  browser,
}, info) => {
  const run = readRun()
  const project = info.project.name
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const owner = run.owners[project]!
  const { member, external } = run.people![project]!
  const checks = guard(page)
  const shared = `Shared ${project} ${run.id}`
  const hidden = `Private ${project} ${run.id}`

  // The owner, in Acme, creates two projects; they are on both (the creator, D3).
  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  const privateUrl = await newProject(page, hidden)
  const sharedUrl = await newProject(page, shared)
  await openTab(page, 'people')
  const people = page.getByTestId('project-people')
  await expect(people).toContainText(owner.name)

  // Add the member and the external from the company's members.
  await people.getByTestId('people-choice').selectOption({ label: member.name })
  await people.getByTestId('people-add-submit').click()
  // The "added to the slate" toast may still be up: find this one by its text.
  await expect(page.getByTestId('toast').filter({ hasText: member.name })).toBeVisible()
  await people
    .getByTestId('people-choice')
    .selectOption({ label: `${external.name} · ${es ? 'Externo' : 'External'}` })
  await people.getByTestId('people-add-submit').click()
  await expect(people.getByTestId('person-external')).toHaveCount(1)
  await expect(people).toContainText(external.name)
  await expectAccessible(page)
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)
  await shot(page, info, '45-project-people')

  // The board: three avatars on the shared card; the people filter is AND.
  await page.goto('/slate')
  await expect(cardIn(page, shared).getByTestId('avatar')).toHaveCount(3)
  await expect(cardIn(page, hidden).getByTestId('avatar')).toHaveCount(1)
  await expectCardFits(page, shared, project)
  const trigger = page.getByTestId('filter-people')
  await trigger.click()
  const popover = page.getByTestId('popover')
  await expectOverlay(page, popover, { name: 'people filter', trigger })
  await popover.getByLabel(external.name).check()
  await expect(cardIn(page, shared)).toBeVisible()
  await expect(cardIn(page, hidden)).toHaveCount(0)
  await popover.getByLabel(owner.name).check()
  await expect(cardIn(page, shared)).toBeVisible()
  await expect(trigger).toContainText(es ? 'Personas · 2' : 'People · 2')
  await expectAccessible(page)
  await shot(page, info, '46-people-filter')
  await page.keyboard.press('Escape')
  await expect(popover).toBeHidden()
  await page.getByTestId('filter-clear').click()
  await expect(cardIn(page, hidden)).toBeVisible()

  // The member: told in the app; sees the shared project only, and works on it.
  const memberContext = await secondPerson(browser, info)
  const mine = await memberContext.newPage()
  const memberChecks = guard(mine)
  await mine.goto('/')
  await signInByCode(mine, member.email, locale)
  await expect(mine.getByTestId('greeting')).toBeVisible()
  await mine.getByTestId('notification-bell').click()
  const panel = mine.getByTestId('popover')
  await expectOverlay(mine, panel, { name: 'notification panel' })
  await expect(panel.getByTestId('notification-added_to_project')).toContainText(owner.name)
  // Review R2: the notification opens the project, and the panel closes.
  await panel.getByTestId('notification-added_to_project').click()
  await expect(mine).toHaveURL(sharedUrl)
  await expect(mine.getByTestId('project-edit')).toBeVisible()
  await expect(panel).toBeHidden()
  await mine.goto('/slate')
  await expect(cardIn(mine, shared)).toBeVisible()
  await expect(cardIn(mine, hidden)).toHaveCount(0)
  await mine.goto(sharedUrl)
  await expect(mine.getByTestId('project-edit')).toBeVisible()
  await expect(mine.getByTestId('comments')).toBeVisible()
  await openTab(mine, 'people')
  await expect(mine.getByTestId('project-people')).toBeVisible()
  await expect(mine.getByTestId('people-add')).toHaveCount(0)
  await mine.goto(privateUrl)
  await expect(mine.getByTestId('project-missing')).toBeVisible()
  await memberChecks.assertClean()
  await memberContext.close()

  // The external: the shared project only, read-only, no budget, notes or comments.
  const externalContext = await secondPerson(browser, info)
  const theirs = await externalContext.newPage()
  const externalChecks = guard(theirs)
  await theirs.goto('/')
  await signInByCode(theirs, external.email, locale)
  await expect(theirs.getByTestId('greeting')).toBeVisible()
  // R7 (P2-01 P7 = A): an external has Projects, not the Board; the board's address sends them there.
  await theirs.goto('/slate')
  await expect(theirs).toHaveURL(/\/projects$/)
  const rowIn = (title: string) => theirs.locator('[data-test^="project-row-"]', { hasText: title })
  await expect(rowIn(shared)).toBeVisible()
  await expect(rowIn(hidden)).toHaveCount(0)
  await expect(theirs.getByTestId('new-project')).toHaveCount(0)
  // P2-05 walk F1: origin and budget would be under "More filters"; open it to look.
  await theirs.getByTestId('filter-more').click()
  // CH-009 F11c, F11f: the production type is the company's and its partners', not an external's.
  await expect(theirs.getByTestId('filter-prod-type')).toHaveCount(0)
  await expect(theirs.getByTestId('filter-budget')).toHaveCount(0)
  await expect(theirs.getByTestId('filter-origin')).toHaveCount(0)
  await theirs.keyboard.press('Escape')
  await expect(theirs.getByTestId('filter-more-panel')).toBeHidden()
  // CH-007 F4: an external's Slate has the List tab only (no Board).
  await expect(theirs.getByTestId('slate-tab-board')).toHaveCount(0)
  await expect(theirs.getByTestId('slate-tab-list')).toHaveAttribute('aria-current', 'page')
  await expectAccessible(theirs)
  await shot(theirs, info, '47-external-projects')
  await theirs.goto(sharedUrl)
  await expect(theirs.getByTestId('project-external')).toBeVisible()
  await expect(theirs.getByTestId('project-edit')).toHaveCount(0)
  await expect(theirs.getByTestId('comments')).toHaveCount(0)
  await expect(theirs.getByTestId('project-internal')).not.toContainText(
    es ? 'Presupuesto' : 'Budget',
  )
  await expect(theirs.getByTestId('link-form')).toHaveCount(0)
  await openTab(theirs, 'people')
  await expect(theirs.getByTestId('project-people')).toContainText(member.name)
  await expect(theirs.getByTestId('people-add')).toHaveCount(0)
  await expectAccessible(theirs)
  expect(
    await theirs.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
  ).toBe(true)
  await shot(theirs, info, '48-external-project')
  await theirs.goto(privateUrl)
  await expect(theirs.getByTestId('project-missing')).toBeVisible()

  // The owner takes the external off (confirmed first); their page says it is not here.
  await page.goto(sharedUrl)
  await openTab(page, 'people')
  const remove = page.getByTestId('project-people').getByRole('button', {
    name: es
      ? `Quitar a ${external.name} del proyecto`
      : `Remove ${external.name} from the project`,
  })
  await remove.click()
  const confirm = page.getByRole('alertdialog').or(page.getByRole('dialog'))
  await expectOverlay(page, confirm, { name: 'remove person confirm' })
  await page.getByTestId('confirm-ok').click()
  // The person rows only: the picker offers them again, which is right.
  await expect(page.getByTestId('project-people').getByTestId('person-external')).toHaveCount(0)
  await theirs.reload()
  await expect(theirs.getByTestId('project-missing')).toBeVisible()
  await externalChecks.assertClean()
  await externalContext.close()
  await checks.assertClean()
})
