import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import NotificationBell from './NotificationBell.vue'
import { useNotificationsStore } from './notificationsStore'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeNotificationsIndex: vi.fn(),
  v1MeNotificationsRead: vi.fn(),
  v1MeNotificationsReadAll: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const note = (id: string, type: string, read = false) => ({
  id,
  type,
  read,
  createdAt: new Date(Date.now() - 3 * 60_000).toISOString(),
  actor: { id: 'u2', name: 'Lucía Pérez' },
  company: { id: 'c1', name: 'Acme Films' },
  data: type === 'role_changed' ? { role: 'admin' } : {},
})

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

describe('NotificationBell', () => {
  it('shows the count (9+), opens the latest, marks all read', async () => {
    useNotificationsStore().set(12)
    vi.mocked(api.v1MeNotificationsIndex).mockResolvedValue(
      reply(200, {
        data: [note('n1', 'invitation_accepted'), note('n2', 'role_changed', true)],
        meta: { nextCursor: null },
      }),
    )
    vi.mocked(api.v1MeNotificationsReadAll).mockResolvedValue(reply(204))
    const wrapper = mountUi(NotificationBell)

    const bell = wrapper.get('[data-test="notification-bell"]')
    // The name is "Notifications, unread: 9+" and keeps the visible count (WCAG 2.5.3).
    expect(bell.text().replace(/\s+/g, ' ').trim()).toBe('Notifications, unread: 9+')
    expect(wrapper.get('[data-test="notification-count"]').text()).toBe('9+')

    await bell.trigger('click')
    await flushPromises()
    expect(api.v1MeNotificationsIndex).toHaveBeenCalledWith({ limit: 8 })
    const panel = document.querySelector('[data-test="notification-panel"]')
    expect(panel?.textContent).toContain('Lucía Pérez accepted your invitation to Acme Films')
    expect(panel?.textContent).toContain('Your role in Acme Films is now Admin')
    expect(panel?.textContent).toContain('3 min. ago')
    await expectNoA11yViolations(document.body)

    ;(document.querySelector('[data-test="notifications-read-all"]') as HTMLElement).click()
    await flushPromises()
    expect(api.v1MeNotificationsReadAll).toHaveBeenCalled()
    expect(useNotificationsStore().unread).toBe(0)
    expect(wrapper.find('[data-test="notification-count"]').exists()).toBe(false)
  })
})
