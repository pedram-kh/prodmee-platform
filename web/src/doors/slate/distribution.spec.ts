import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectDistribution from './ProjectDistribution.vue'
import { detail } from './fixtures'

/* P2-05 B-S7: the distribution list and notify (QB6 = C, DB-5 = A). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsDistributionIndex: vi.fn(),
  v1ProjectsDistributionStore: vi.fn(),
  v1ProjectsDistributionDestroy: vi.fn(),
  v1ProjectsDistributionAddresses: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

async function mountList() {
  vi.mocked(api.v1ProjectsDistributionIndex).mockResolvedValue(
    reply(200, {
      data: [
        { id: 'c1', name: 'Ana Torres', email: 'ana@x.test', group: 'cast' },
        { id: 'c2', name: 'Carl', email: null, group: 'crew' },
      ],
    }),
  )
  const wrapper = mountUi(ProjectDistribution, { props: { project: detail() } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('ProjectDistribution', () => {
  it('lists contacts by group; a contact without email says so', async () => {
    const wrapper = await mountList()
    expect(wrapper.get('[data-test="distribution-cast"]').text()).toContain('ana@x.test')
    expect(wrapper.get('[data-test="distribution-crew"]').text()).toContain('No email')
    expect(wrapper.get('[data-test="distribution-other"]').text()).toContain('Nobody yet.')
    await expectNoA11yViolations(wrapper.element)
  })

  it("notify: a draft in the person's own mail program, the group in BCC, naming the project, no attachment", async () => {
    const wrapper = await mountList()
    vi.mocked(api.v1ProjectsDistributionAddresses).mockResolvedValue(
      reply(200, { data: { addresses: ['ana@x.test', 'bea+1@x.test'], total: 2, capped: false } }),
    )
    await wrapper.get('select[data-test="notify-group"]').setValue('cast')
    await wrapper.get('[data-test="notify-prepare"]').trigger('click')
    await flushPromises()
    expect(api.v1ProjectsDistributionAddresses).toHaveBeenCalledWith('p1', { group: 'cast' })
    const href = wrapper.get('[data-test="notify-open"]').attributes('href')!
    expect(href.startsWith('mailto:?bcc=ana%40x.test,bea%2B1%40x.test&subject=')).toBe(true)
    const body = decodeURIComponent(
      new URLSearchParams(href.slice('mailto:?'.length)).get('body') ?? '',
    )
    expect(decodeURIComponent(href)).toContain('The Invisible Border: news from the production')
    expect(body).toContain('The Invisible Border')
    expect(body.toLowerCase()).not.toContain('attach')
    expect(wrapper.text()).toContain('Prodmee sends nothing.')
  })

  it('more than 100 addresses: no draft link, "Copy addresses" instead', async () => {
    const wrapper = await mountList()
    vi.mocked(api.v1ProjectsDistributionAddresses).mockResolvedValue(
      reply(200, {
        data: {
          addresses: Array.from({ length: 100 }, (_, i) => `p${i}@x.test`),
          total: 140,
          capped: true,
        },
      }),
    )
    await wrapper.get('[data-test="notify-prepare"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="notify-open"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="notify-capped"]').text()).toContain('140 addresses')
    expect(wrapper.find('[data-test="notify-copy"]').exists()).toBe(true)
  })
})
