import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import { expectNoA11yViolations } from '@/test/axe'
import { createAppI18n } from '@/i18n'
import { mountUi, testRouter } from '@/test/mount'
import AdminCompanyPage from './AdminCompanyPage.vue'
import AdminFlagsPage from './AdminFlagsPage.vue'
import AdminUserPage from './AdminUserPage.vue'

vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async () => 'data:image/png;base64,QR') } }))
vi.mock('@/api/generated/prodmee', () => ({
  v1AdminSecondFactorShow: vi.fn(),
  v1AdminSecondFactorEnrol: vi.fn(),
  v1AdminSecondFactorConfirm: vi.fn(),
  v1AdminSecondFactorVerify: vi.fn(),
  v1AdminCompaniesShow: vi.fn(),
  v1AdminCompaniesSuspend: vi.fn(),
  v1AdminCompaniesReactivate: vi.fn(),
  v1AdminFlagsIndex: vi.fn(),
  v1AdminFlagsUpdate: vi.fn(),
  v1AdminUsersShow: vi.fn(),
  v1AdminUsersDisable: vi.fn(),
  v1AdminUsersEnable: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const later = new Date(Date.now() + 3_600_000).toISOString()
const status = (over: Record<string, unknown> = {}) => ({
  data: { enrolled: true, enrolmentOpen: false, verifiedUntil: later, lockedUntil: null, ...over },
})
const company = (over: Record<string, unknown> = {}) => ({
  id: 'c1',
  name: 'Acme Films',
  slug: 'acme-films',
  status: 'active',
  createdAt: '2026-11-01T10:00:00Z',
  members: 3,
  owners: [{ id: 'u1', name: 'Ana García', email: 'ana@acme.test' }],
  usage: { month: '2026-11', totals: {}, byModel: [] },
  flags: [{ flag: 'sicala.enabled', value: true }],
  storage: { quotaBytes: null, defaultBytes: 50 * 1024 * 1024 * 1024 },
  ...over,
})

function confirmDialog(ok: boolean): void {
  ;(
    document.querySelector(`[data-test="${ok ? 'confirm-ok' : 'confirm-cancel'}"]`) as HTMLElement
  ).click()
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1AdminCompaniesShow).mockResolvedValue(reply(200, { data: company() }))
  vi.mocked(api.v1AdminFlagsIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe('the admin gate (P1-07, D2, D5)', () => {
  it('is "not found" for anyone but a platform admin', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(
      reply(404, { error: { code: 'not_found' } }),
    )
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    expect(wrapper.find('[data-test="admin-not-found"]').exists()).toBe(true)
    // TD-052: a page asks for its data only once the console is open on this device.
    expect(api.v1AdminFlagsIndex).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(false)
  })

  it('says enrolment is closed when no operator has opened it', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(
      reply(200, status({ enrolled: false, verifiedUntil: null })),
    )
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    expect(wrapper.find('[data-test="enrolment-closed"]').text()).toContain(
      'user:second-factor --open',
    )
  })

  it('sets up the second factor: QR and key, a first code, then the recovery codes once', async () => {
    vi.mocked(api.v1AdminSecondFactorShow)
      .mockResolvedValueOnce(
        reply(200, status({ enrolled: false, enrolmentOpen: true, verifiedUntil: null })),
      )
      .mockResolvedValue(reply(200, status()))
    vi.mocked(api.v1AdminSecondFactorEnrol).mockResolvedValue(
      reply(200, {
        data: {
          secret: 'JBSWY3DPEHPK3PXP',
          uri: 'otpauth://totp/Prodmee:a?secret=JBSWY3DPEHPK3PXP',
        },
      }),
    )
    vi.mocked(api.v1AdminSecondFactorConfirm).mockResolvedValue(
      reply(200, { data: { recoveryCodes: ['aaaaa-bbbbb', 'ccccc-ddddd'] } }),
    )
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    expect(wrapper.get('[data-test="second-factor-key"]').text()).toBe('JBSWY3DPEHPK3PXP')
    expect(wrapper.find('img').attributes('src')).toBe('data:image/png;base64,QR')

    await wrapper.get('[data-test="second-factor-code"]').setValue('123456')
    await wrapper.get('[data-test="second-factor-setup"] form').trigger('submit')
    await flushPromises()
    expect(api.v1AdminSecondFactorConfirm).toHaveBeenCalledWith({ code: '123456' })
    expect(wrapper.get('[data-test="recovery-codes"]').text()).toContain('aaaaa-bbbbb')
    // The key is gone from the screen once confirmed.
    expect(wrapper.find('[data-test="second-factor-key"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)

    await wrapper.get('[data-test="recovery-saved"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(true)
  })

  it('asks for a code on this device; a wrong one shows why; a right one opens the area', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(
      reply(200, status({ verifiedUntil: null })),
    )
    vi.mocked(api.v1AdminSecondFactorVerify)
      .mockResolvedValueOnce(reply(422, { error: { code: 'second_factor_invalid' } }))
      .mockResolvedValueOnce(reply(200, status()))
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(false)

    await wrapper.get('[data-test="second-factor-code"]').setValue('000000')
    await wrapper.get('[data-test="second-factor-form"]').trigger('submit')
    await flushPromises()
    expect(wrapper.get('[data-test="second-factor-error"]').text()).toContain('not valid')

    await wrapper.get('[data-test="second-factor-code"]').setValue('123456')
    await wrapper.get('[data-test="second-factor-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1AdminSecondFactorVerify).toHaveBeenLastCalledWith({ code: '123456' })
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(true)
  })

  it('a recovery code can be used instead', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(
      reply(200, status({ verifiedUntil: null })),
    )
    vi.mocked(api.v1AdminSecondFactorVerify).mockResolvedValue(reply(200, status()))
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    await wrapper.get('[data-test="second-factor-recovery"]').trigger('click')
    await wrapper.get('[data-test="second-factor-code"]').setValue(' aaaaa-bbbbb ')
    await wrapper.get('[data-test="second-factor-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1AdminSecondFactorVerify).toHaveBeenCalledWith({ recoveryCode: 'aaaaa-bbbbb' })
  })
})

describe('sensitive actions (P3: a code from the last 15 minutes)', () => {
  it('suspending asks for a fresh code when the API says so, then suspends', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status()))
    vi.mocked(api.v1AdminCompaniesSuspend)
      .mockResolvedValueOnce(reply(403, { error: { code: 'second_factor_stale' } }))
      .mockResolvedValueOnce(reply(200, { data: company({ status: 'suspended' }) }))
    vi.mocked(api.v1AdminSecondFactorVerify).mockResolvedValue(reply(200, status()))
    const wrapper = mountUi({ render: () => h('div', [h(AdminCompanyPage), h(PmConfirm)]) })
    await flushPromises()

    await wrapper.get('[data-test="admin-company-suspend"]').trigger('click')
    await flushPromises()
    confirmDialog(true)
    await flushPromises()
    // The step-up dialog is open; nothing suspended yet beyond the refused first try.
    const code = document.querySelector(
      '[role="dialog"] [data-test="second-factor-code"]',
    ) as HTMLInputElement
    expect(code).not.toBeNull()
    code.value = '654321'
    code.dispatchEvent(new Event('input'))
    ;(
      document.querySelector('[role="dialog"] [data-test="second-factor-form"]') as HTMLFormElement
    ).dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(api.v1AdminSecondFactorVerify).toHaveBeenCalledWith({ code: '654321' })
    expect(api.v1AdminCompaniesSuspend).toHaveBeenCalledTimes(2)
    expect(wrapper.get('[data-test="admin-company-status"]').text()).toBe('Suspended')
  })

  it('a refused disable says why (the last owner of a company)', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status()))
    vi.mocked(api.v1AdminUsersShow).mockResolvedValue(
      reply(200, {
        data: {
          id: 'u1',
          name: 'Ana García',
          email: 'ana@acme.test',
          status: 'active',
          platformAdmin: false,
          createdAt: '2026-11-01T10:00:00Z',
          memberships: [
            {
              companyId: 'c1',
              name: 'Acme Films',
              companyStatus: 'active',
              role: 'owner',
              status: 'active',
              lastOwner: true,
            },
            {
              companyId: 'c2',
              name: 'Beta Studio',
              companyStatus: 'active',
              role: 'owner',
              status: 'active',
              lastOwner: false,
            },
          ],
        },
      }),
    )
    vi.mocked(api.v1AdminUsersDisable).mockResolvedValue(
      reply(409, { error: { code: 'last_owner' } }),
    )
    const wrapper = mountUi({ render: () => h('div', [h(AdminUserPage), h(PmConfirm)]) })
    await flushPromises()
    expect(wrapper.get('[data-test="admin-user-companies"]').text()).toContain('Acme Films')

    await wrapper.get('[data-test="admin-user-disable"]').trigger('click')
    await flushPromises()
    confirmDialog(true)
    await flushPromises()
    const refusal = wrapper.get('[data-test="admin-user-refusal"]').text()
    expect(refusal).toContain('marked “Last owner” below')
    expect(refusal).not.toContain('above')
    // Exactly the companies that block the disable are marked (walk F4).
    expect(wrapper.find('[data-test="admin-user-last-owner-c1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="admin-user-last-owner-c2"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="admin-user-status"]').text()).toBe('Active')
    await expectNoA11yViolations(wrapper.element)
  })

  it('a disabled account: the column is "Membership", with a note that memberships are kept (walk F5)', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status()))
    vi.mocked(api.v1AdminUsersShow).mockResolvedValue(
      reply(200, {
        data: {
          id: 'u1',
          name: 'Ana García',
          email: 'ana@acme.test',
          status: 'disabled',
          platformAdmin: false,
          createdAt: '2026-11-01T10:00:00Z',
          memberships: [
            {
              companyId: 'c1',
              name: 'Acme Films',
              companyStatus: 'active',
              role: 'member',
              status: 'active',
              lastOwner: false,
            },
          ],
        },
      }),
    )
    const wrapper = mountUi(AdminUserPage)
    await flushPromises()
    expect(wrapper.findAll('[data-test="admin-user-companies"] th').map((th) => th.text())).toEqual(
      ['Company', 'Role', 'Membership'],
    )
    expect(wrapper.get('[data-test="admin-user-disabled-note"]').text()).toContain(
      'memberships are kept',
    )
  })

  it('content.enabled (CH-012): the whole platform, and each company kept out or following', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status()))
    vi.mocked(api.v1AdminFlagsIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            flag: 'content.enabled',
            scope: 'global_company',
            globalValue: false,
            overrides: [],
            companies: [{ companyId: 'c1', companyName: 'Acme', value: true }],
          },
        ],
      }),
    )
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    const card = wrapper.get('[data-test="admin-flag-content.enabled"]')
    expect(card.text()).toContain('Content marketplace')
    expect(card.text()).toContain('a company can be kept out')
    expect(card.find('[data-test="admin-flag-toggle-content.enabled"]').exists()).toBe(true)
    expect(card.find('[data-test="admin-flag-toggle-content.enabled-c1"]').exists()).toBe(true)
    expect(card.text()).toContain('Off keeps this company out of Content')
    await expectNoA11yViolations(wrapper.element)
  })

  it('has no tab row any more: the sections are in the left menu (P4 run 2 W3)', async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status()))
    const wrapper = mountUi(AdminFlagsPage)
    await flushPromises()
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(true)
    expect(wrapper.find('[data-test^="admin-tab-"]').exists()).toBe(false)
    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it("a section's address opened directly still asks for the second factor (P4 run 2 W3)", async () => {
    vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(
      reply(200, status({ verifiedUntil: null })),
    )
    const router = testRouter()
    await router.push('/admin/flags')
    await router.isReady()
    const wrapper = mountUi(AdminFlagsPage, {
      global: { plugins: [createAppI18n('en'), router] },
    })
    await flushPromises()
    expect(wrapper.find('[data-test="second-factor-form"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="admin-open"]').exists()).toBe(false)
    expect(api.v1AdminFlagsIndex).not.toHaveBeenCalled()
  })
})
