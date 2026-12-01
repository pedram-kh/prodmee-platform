import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import TimeZoneCard from './TimeZoneCard.vue'

/* CH-010 P3, K5: My profile's time zone; without one, UTC, and the card says so. */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1MeUpdate: vi.fn(),
}))

const ana = { id: 'u1', name: 'Ana García', timeZone: null as string | null }

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

describe('TimeZoneCard', () => {
  it('says UTC is used while none is set, in English and Spanish', async () => {
    useAuthStore().user = { ...ana } as never
    const en = mountUi(TimeZoneCard)
    expect(en.get('[data-test="profile-time-zone-utc"]').text()).toContain('UTC is used')
    await expectNoA11yViolations(en.element)
    const es = mountUi(TimeZoneCard, {}, 'es')
    expect(es.get('[data-test="profile-time-zone-utc"]').text()).toContain('se usa UTC')
  })

  it('saves a chosen zone at once and drops the UTC note', async () => {
    useAuthStore().user = { ...ana } as never
    vi.mocked(api.v1MeUpdate).mockResolvedValue({
      status: 200,
      data: { data: { ...ana, timeZone: 'Europe/Madrid' } },
      headers: new Headers(),
    } as never)
    const wrapper = mountUi(TimeZoneCard)
    const select = wrapper.get('[data-test="profile-time-zone-select"]')
    const control = select.element.tagName === 'SELECT' ? select : select.get('select')
    await control.setValue('Europe/Madrid')
    await flushPromises()
    expect(api.v1MeUpdate).toHaveBeenCalledWith({ timeZone: 'Europe/Madrid' })
    expect(wrapper.find('[data-test="profile-time-zone-utc"]').exists()).toBe(false)
  })
})
