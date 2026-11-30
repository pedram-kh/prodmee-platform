// P1-06 (D4, D8, D12, C1, C2, C7): Sícala end to end on the scripted model (e2e/sicala-script.json).
// Open the panel; ask about the team (a read tool, streamed); a proposed invitation shows the exact
// email and role, is rejected (nothing happens), proposed again and confirmed (the invitation
// exists); the conversation is in the history with its title; Settings → Sícala shows the usage.
import {
  expect,
  expectAccessible,
  expectFloating,
  expectOverlay,
  guard,
  openSidebar,
  shot,
  test,
} from './support'

test('sicala: read, propose, reject, confirm, history, usage', async ({ page }, info) => {
  const locale = String(info.project.metadata.locale)
  const es = locale === 'es'
  const checks = guard(page)

  await page.goto('/')
  await openSidebar(page)
  await page
    .getByTestId('company-switcher')
    .selectOption({ label: es ? 'Acme Films · Propietario' : 'Acme Films · Owner' })
  await expect(page.getByTestId('home-company')).toContainText('Acme Films')
  if (info.project.name === 'phone') await page.keyboard.press('Escape')

  // The launcher opens the panel. Desktop (CH-007 F9): over the page, not modal, the page keeps its
  // width and stays usable; a click on the page keeps it open. Phones: a full-screen overlay.
  const launcher = page.getByTestId('sicala-launcher')
  await expect(launcher).toBeVisible()
  await launcher.click()
  const panel = page.getByTestId('sicala-panel')
  if (info.project.name === 'phone') {
    await expectOverlay(page, panel, { name: 'Sícala panel', covers: [page.locator('main')] })
  } else {
    await expectFloating(page, panel, page.locator('main'))
    await page.getByTestId('home-company').click()
    await expect(panel).toBeVisible()
    await expect(page.getByTestId('sicala-input')).toBeVisible()
  }
  await expectAccessible(page)
  await shot(page, info, '24-sicala-empty')

  // Send is enabled only when nothing is streaming and the draft has text. The reply's text shows
  // before its stream ends, and Enter during a stream is ignored, so every message waits for it
  // (found by the gate board of b373381: the phone run pressed Enter while the reply still streamed).
  const input = panel.getByTestId('sicala-input')
  const send = async (text: string) => {
    await input.fill(text)
    await expect(panel.getByTestId('sicala-send')).toBeEnabled()
    await input.press('Enter')
  }

  // A read tool: a status line, then the streamed reply.
  await send(es ? '¿Quién está en mi equipo?' : 'Who is on my team?')
  await expect(panel.getByTestId('sicala-status-list_team_members')).toBeVisible()
  await expect(panel.getByTestId('sicala-reply').last()).toContainText('Here is your team')

  // A proposed invitation: the exact email and role; Reject changes nothing (D4).
  await send(es ? 'Invita a Sícala Guest' : 'Invite Sícala Guest')
  const card = panel.getByTestId('proposal-invite_member').last()
  await expect(card.getByTestId('proposal-email')).toHaveText('sicala-guest@example.test')
  await expect(card.getByTestId('proposal-role')).toHaveText(es ? 'Miembro' : 'Member')
  await expectAccessible(page)
  await shot(page, info, '25-sicala-proposal')
  await card.getByTestId('proposal-reject').click()
  await expect(card.getByTestId('proposal-outcome')).toHaveText(es ? 'No se hizo' : 'Not done')

  // Proposed again and confirmed: the invitation is made by the Team page's own action.
  await send(es ? 'Invítala otra vez' : 'Invite them again')
  const second = panel.getByTestId('proposal-invite_member').last()
  await expect(second.getByTestId('proposal-confirm')).toBeVisible()
  await second.getByTestId('proposal-confirm').click()
  await expect(second.getByTestId('proposal-outcome')).toHaveText(es ? 'Hecho' : 'Done')
  await shot(page, info, '26-sicala-confirmed')

  // The history: this conversation, with the title written from the first exchange (C7).
  await panel.getByTestId('sicala-history').click()
  const conversations = panel.getByTestId('sicala-conversations')
  await expect(conversations.getByTestId('sicala-conversation-open').first()).toBeVisible()
  await expectAccessible(page)
  await shot(page, info, '27-sicala-history')
  await panel.getByTestId('sicala-close').click()
  await expect(panel).toBeHidden()

  // The invitation exists on the Team page.
  await page.goto('/members')
  await expect(page.getByTestId('invitation-sicala-guest@example.test')).toBeVisible()

  // Settings → Sícala: the calls are counted against the budget.
  await page.goto('/company/sicala')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Sícala')
  await expect(page.getByTestId('sicala-calls')).not.toHaveText('0')
  await expect(page.getByTestId('sicala-key-state')).toBeVisible()
  // CH-007 F7: the company's Sícala costs are hidden (the default): percentages, no money, no
  // budget field.
  await expect(page.getByTestId('sicala-budget')).toContainText('%')
  await expect(page.getByTestId('sicala-allowance')).toContainText('%')
  await expect(page.getByTestId('sicala-cap')).toHaveCount(0)
  expect(await page.locator('main').innerText()).not.toMatch(/\$\s?\d|US\$|\d\s?\$/)
  await expectAccessible(page)
  await shot(page, info, '28-sicala-settings')

  await checks.assertClean()
})
