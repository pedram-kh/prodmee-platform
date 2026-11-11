import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

import HealthPage from './HealthPage.vue'
import { createAppI18n } from '@/i18n'
import { v1Health, type V1Health200Data, type v1HealthResponse } from '@/api/generated/prodmee'

vi.mock('@/api/generated/prodmee', () => ({ v1Health: vi.fn() }))

const mockedFetch = vi.mocked(v1Health)

const allOk: V1Health200Data = {
  status: 'ok',
  checks: { database: 'ok', redis: 'ok', storage: 'ok' },
}

// The generated client resolves to { status, data: <response body>, headers }.
function reply(status: 200 | 503, report: V1Health200Data): v1HealthResponse {
  return { status, data: { data: report }, headers: new Headers() } as v1HealthResponse
}

function mountPage() {
  return mount(HealthPage, { global: { plugins: [createAppI18n('en')] } })
}

describe('HealthPage', () => {
  beforeEach(() => {
    mockedFetch.mockReset()
  })

  it('shows ok for every check', async () => {
    mockedFetch.mockResolvedValue(reply(200, allOk))
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.get('[data-test="overall"]').text()).toBe('All systems working')
    for (const [key, label] of [
      ['database', 'Database'],
      ['redis', 'Cache and queues (Redis)'],
      ['storage', 'File storage'],
    ]) {
      const row = wrapper.get(`[data-test="check-${key}"]`).text()
      expect(row).toContain(label)
      expect(row).toContain('OK')
    }
  })

  it('shows the failing check', async () => {
    mockedFetch.mockResolvedValue(
      reply(503, {
        status: 'failing',
        checks: { database: 'ok', redis: 'failing', storage: 'ok' },
      }),
    )
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.get('[data-test="overall"]').text()).toBe('Some systems are failing')
    expect(wrapper.get('[data-test="check-redis"]').text()).toContain('Failing')
    expect(wrapper.get('[data-test="check-database"]').text()).toContain('OK')
  })

  it('shows the unreachable state when the request fails', async () => {
    mockedFetch.mockRejectedValue(new Error('network down'))
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.get('[data-test="unreachable"]').text()).toBe('The API cannot be reached.')
    expect(wrapper.find('[data-test="overall"]').exists()).toBe(false)
  })

  it('shows the unreachable state on an unexpected status', async () => {
    mockedFetch.mockResolvedValue({
      status: 500,
      data: {},
      headers: new Headers(),
    } as unknown as v1HealthResponse)
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.get('[data-test="unreachable"]').text()).toBe('The API cannot be reached.')
    expect(wrapper.find('[data-test="overall"]').exists()).toBe(false)
  })

  it('renders in Spanish', async () => {
    mockedFetch.mockResolvedValue(
      reply(503, {
        status: 'failing',
        checks: { database: 'ok', redis: 'ok', storage: 'failing' },
      }),
    )
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.get('[data-test="locale-es"]').trigger('click')

    expect(wrapper.get('h1').text()).toBe('Estado del sistema')
    expect(wrapper.get('[data-test="overall"]').text()).toBe('Algunos sistemas fallan')
    expect(wrapper.get('[data-test="check-storage"]').text()).toContain(
      'Almacenamiento de archivos',
    )
    expect(wrapper.get('[data-test="check-storage"]').text()).toContain('Con fallos')
    expect(wrapper.get('[data-test="retry"]').text()).toBe('Volver a comprobar')
    expect(document.documentElement.lang).toBe('es')
  })
})
