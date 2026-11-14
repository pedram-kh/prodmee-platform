import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import PmToaster from '@/shared/design-system/PmToaster.vue'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SecurityPage from './SecurityPage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1MeDevicesIndex: vi.fn(),
  v1MeDevicesDestroy: vi.fn(),
  v1MeDevicesSignOutOthers: vi.fn(),
  v1CompanyLeave: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const NJ = '0192f0c8-0000-7000-8000-00000000000b'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const device = (id: string, current: boolean, over: Record<string, unknown> = {}) => ({
  id,
  deviceLabel: 'Firefox on macOS',
  countryCode: 'ES',
  signedInAt: '2026-11-14T10:00:00Z',
  lastUsedAt: '2026-11-14T11:00:00Z',
  expiresAt: '2026-12-14T10:00:00Z',
  current,
  ...over,
})

function confirmDialog(ok: boolean): void {
  ;(
    document.querySelector(`[data-test="${ok ? 'confirm-ok' : 'confirm-cancel'}"]`) as HTMLElement
  ).click()
}

async function mountPage() {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, {
      data: [
        { id: ACME, name: 'Acme Films', role: 'owner', logo: null },
        { id: NJ, name: 'Nightjar', role: 'external', logo: null },
      ],
    }),
  )
  setCompany(ACME)
  await useCompanyStore().load()
  const wrapper = mountUi({ render: () => h('div', [h(SecurityPage), h(PmConfirm), h(PmToaster)]) })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1MeDevicesIndex).mockResolvedValue(
    reply(200, {
      data: [
        device('d1', true, { deviceLabel: 'Safari on iOS', countryCode: null }),
        device('d2', false),
      ],
    }),
  )
})

describe('Security (P1-07, D6)', () => {
  it('lists your devices with this one marked and the country by name; signs one out', async () => {
    const wrapper = await mountPage()
    const devices = wrapper.get('[data-test="devices"]').text()
    expect(devices).toContain('Safari on iOS')
    expect(devices).toContain('This device')
    expect(devices).toContain('Unknown')
    expect(devices).toContain('Spain')
    // No sign-out button on the device you are using.
    expect(wrapper.findAll('[data-test="device-sign-out"]')).toHaveLength(1)

    vi.mocked(api.v1MeDevicesDestroy).mockResolvedValue(reply(204))
    await wrapper.get('[data-test="device-sign-out"]').trigger('click')
    await flushPromises()
    expect(api.v1MeDevicesDestroy).toHaveBeenCalledWith('d2')
    await expectNoA11yViolations(wrapper.element)
  })

  it('signs out everywhere else after a confirmation', async () => {
    const wrapper = await mountPage()
    vi.mocked(api.v1MeDevicesSignOutOthers).mockResolvedValue(
      reply(200, { data: { signedOut: 1 } }),
    )
    await wrapper.get('[data-test="devices-sign-out-others"]').trigger('click')
    await flushPromises()
    confirmDialog(true)
    await flushPromises()
    expect(api.v1MeDevicesSignOutOthers).toHaveBeenCalledOnce()
  })

  it('leaves a company that is not the active one, naming it in X-Company; the last owner is told why not', async () => {
    const wrapper = await mountPage()
    expect(wrapper.get('[data-test="my-companies"]').text()).toContain('Nightjar')

    vi.mocked(api.v1CompanyLeave).mockResolvedValue(reply(204))
    await wrapper.get('[data-test="leave-Nightjar"]').trigger('click')
    await flushPromises()
    confirmDialog(true)
    await flushPromises()
    expect(api.v1CompanyLeave).toHaveBeenCalledWith({ headers: { 'X-Company': NJ } })
    // The active company stays chosen.
    expect(useCompanyStore().activeId).toBe(ACME)

    vi.mocked(api.v1CompanyLeave).mockResolvedValue(reply(409, { error: { code: 'last_owner' } }))
    await wrapper.get('[data-test="leave-Acme Films"]').trigger('click')
    await flushPromises()
    confirmDialog(true)
    await flushPromises()
    expect(document.body.textContent).toContain('You are the last owner')
  })
})
