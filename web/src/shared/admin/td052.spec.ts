import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { Component } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { mountUi } from '@/test/mount'
import AdminActivityPage from './AdminActivityPage.vue'
import AdminCompaniesPage from './AdminCompaniesPage.vue'
import AdminCompanyPage from './AdminCompanyPage.vue'
import AdminFlagsPage from './AdminFlagsPage.vue'
import AdminUsagePage from './AdminUsagePage.vue'
import AdminUserPage from './AdminUserPage.vue'
import AdminUsersPage from './AdminUsersPage.vue'

/*
 * TD-052 (P2-01, D9, C4), both forms, on all seven console pages:
 * 1. right after the second-factor code is accepted, the page shows its data without a reload
 *    (it used to load while the gate still asked for the code, get 403, and never ask again);
 * 2. when the 12-hour pass ends on an open page, the next read brings the code prompt back, and
 *    the page loads again once the code is accepted (it used to stay "open" and show nothing).
 */
vi.mock('@/api/generated/prodmee', () => ({
  v1AdminSecondFactorShow: vi.fn(),
  v1AdminSecondFactorEnrol: vi.fn(),
  v1AdminSecondFactorConfirm: vi.fn(),
  v1AdminSecondFactorVerify: vi.fn(),
  v1AdminActivity: vi.fn(),
  v1AdminCompaniesIndex: vi.fn(),
  v1AdminCompaniesStore: vi.fn(),
  v1AdminCompaniesShow: vi.fn(),
  v1AdminCompaniesSuspend: vi.fn(),
  v1AdminCompaniesReactivate: vi.fn(),
  v1AdminFlagsIndex: vi.fn(),
  v1AdminFlagsUpdate: vi.fn(),
  v1AdminUsage: vi.fn(),
  v1AdminUsersIndex: vi.fn(),
  v1AdminUsersShow: vi.fn(),
  v1AdminUsersDisable: vi.fn(),
  v1AdminUsersEnable: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const refused = () => reply(403, { error: { code: 'second_factor_required', message: '' } })
const later = () => new Date(Date.now() + 3_600_000).toISOString()
const status = (verifiedUntil: string | null) => ({
  data: { enrolled: true, enrolmentOpen: false, verifiedUntil, lockedUntil: null },
})
const company = {
  id: 'c1',
  name: 'Acme Films',
  slug: 'acme',
  status: 'active',
  createdAt: '2026-11-01T10:00:00Z',
  members: 3,
  owners: [],
  usage: { month: '2026-11', totals: {}, byModel: [] },
  flags: [],
  storage: { quotaBytes: null, defaultBytes: 50 * 1024 * 1024 * 1024 },
}
const user = {
  id: 'u1',
  name: 'Ana García',
  email: 'ana@acme.test',
  status: 'active',
  platformAdmin: false,
  createdAt: '2026-11-01T10:00:00Z',
  lastLoginAt: null,
  memberships: [],
}

interface Case {
  page: Component
  read: () => ReturnType<typeof vi.fn>
  data: () => unknown
  shows: string
}
const cases: Record<string, Case> = {
  companies: {
    page: AdminCompaniesPage,
    read: () => vi.mocked(api.v1AdminCompaniesIndex),
    data: () => ({ data: [{ ...company }], meta: { nextCursor: null } }),
    shows: 'Acme Films',
  },
  company: {
    page: AdminCompanyPage,
    read: () => vi.mocked(api.v1AdminCompaniesShow),
    data: () => ({ data: company }),
    shows: 'Acme Films',
  },
  users: {
    page: AdminUsersPage,
    read: () => vi.mocked(api.v1AdminUsersIndex),
    data: () => ({ data: [user], meta: { nextCursor: null } }),
    shows: 'ana@acme.test',
  },
  user: {
    page: AdminUserPage,
    read: () => vi.mocked(api.v1AdminUsersShow),
    data: () => ({ data: user }),
    shows: 'ana@acme.test',
  },
  flags: {
    page: AdminFlagsPage,
    read: () => vi.mocked(api.v1AdminFlagsIndex),
    data: () => ({
      data: [{ flag: 'mail.outbound', scope: 'global', value: true, companies: [] }],
    }),
    shows: 'mail.outbound',
  },
  usage: {
    page: AdminUsagePage,
    read: () => vi.mocked(api.v1AdminUsage),
    data: () => ({
      data: {
        month: '2026-11',
        totals: { calls: 7, costMicros: 0, platformCostMicros: 0 },
        rows: [],
      },
    }),
    shows: '7',
  },
  activity: {
    page: AdminActivityPage,
    read: () => vi.mocked(api.v1AdminActivity),
    data: () => ({
      data: [
        {
          id: 'a1',
          event: 'company.created',
          actorName: 'Ana García',
          subjectLabel: 'Acme Films',
          properties: {},
          createdAt: '2026-11-01T10:00:00Z',
        },
      ],
      meta: { nextCursor: null },
    }),
    shows: 'Acme Films',
  },
}

function mountPage(page: Component) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:any(.*)*', component: { render: () => null } }],
  })
  void router.push('/admin/x/c1')
  return mountUi(page, { global: { plugins: [createAppI18n('en'), router] } })
}

async function enterCode(wrapper: ReturnType<typeof mountPage>): Promise<void> {
  vi.mocked(api.v1AdminSecondFactorVerify).mockResolvedValue(reply(200, status(later())))
  await wrapper.get('[data-test="second-factor-code"]').setValue('123456')
  await wrapper.get('[data-test="second-factor-form"]').trigger('submit')
  await flushPromises()
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
})

describe('TD-052: console pages load once the code is accepted, without a reload', () => {
  for (const [name, c] of Object.entries(cases)) {
    it(`${name}: nothing is asked before the code; the data shows right after it`, async () => {
      vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status(null)))
      c.read().mockResolvedValue(reply(200, c.data()))
      const wrapper = mountPage(c.page)
      await flushPromises()
      expect(wrapper.find('[data-test="second-factor-form"]').exists()).toBe(true)
      expect(c.read()).not.toHaveBeenCalled()

      await enterCode(wrapper)

      expect(c.read()).toHaveBeenCalledTimes(1)
      expect(wrapper.text()).toContain(c.shows)
    })

    it(`${name}: a pass that ended brings the code prompt back, then the page loads again`, async () => {
      vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(reply(200, status(later())))
      c.read().mockResolvedValueOnce(refused())
      const wrapper = mountPage(c.page)
      await flushPromises()
      expect(c.read()).toHaveBeenCalledTimes(1)
      expect(wrapper.find('[data-test="second-factor-form"]').exists()).toBe(true)

      c.read().mockResolvedValue(reply(200, c.data()))
      await enterCode(wrapper)

      expect(c.read()).toHaveBeenCalledTimes(2)
      expect(wrapper.text()).toContain(c.shows)
    })
  }
})
