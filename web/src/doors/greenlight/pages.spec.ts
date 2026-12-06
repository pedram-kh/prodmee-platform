import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { GreenlightRowResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { PmConfirm } from '@/shared/design-system'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import GreenlightListPage from './GreenlightListPage.vue'
import GreenlightPipelinePage from './GreenlightPipelinePage.vue'
import { answer, ok, pipeline, PROJECT_ID, reply } from './fixtures'

/* P3 A8: the Greenlight page (the list) and the pipeline-only page (C1). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1GreenlightIndex: vi.fn(),
  v1GreenlightShow: vi.fn(),
  v1GreenlightCancel: vi.fn(),
}))

const $ = (sel: string) => document.querySelector<HTMLElement>(sel)
const $$ = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]

function row(over: Partial<GreenlightRowResource> = {}): GreenlightRowResource {
  return {
    projectId: 'p1',
    title: 'Costa Norte',
    format: { code: 'film', optionId: null, name: null, hidden: false },
    genre: { code: 'drama', optionId: null, name: null, hidden: false },
    archived: false,
    stage: 'committee',
    status: 'open',
    round: 1,
    devLoops: 0,
    waitingForMe: true,
    openProject: false,
    updatedAt: '2026-11-27T10:00:00Z',
    ...over,
  }
}

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/greenlight', name: 'greenlight', component: { render: () => null } },
      {
        path: '/greenlight/:projectId',
        name: 'greenlight-pipeline',
        component: GreenlightPipelinePage,
      },
      { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
    ],
  })
}

/** The page header teleports into the shell; here it renders in place (no target). */
beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('GreenlightListPage', () => {
  it('lists the pipelines: stage, status pill, "Waiting for your vote", a link to the right page', async () => {
    vi.mocked(api.v1GreenlightIndex).mockResolvedValue(
      reply(200, {
        data: [
          row(),
          row({
            projectId: 'p2',
            title: 'Río Seco',
            status: 'passed',
            stage: 'gutcheck',
            waitingForMe: false,
            openProject: true,
          }),
        ],
      }),
    )
    const r = router()
    const wrapper = mountUi(GreenlightListPage, {
      global: { plugins: [createAppI18n('en'), r] },
    })
    await flushPromises()
    expect($$('[data-test="gl-row-status"]').map((b) => b.textContent?.trim())).toEqual([
      'In progress',
      'Not approved',
    ])
    expect($$('[data-test="gl-row-waiting"]').map((b) => b.textContent?.trim())).toEqual([
      'Waiting for your vote',
    ])
    expect($$('[data-test="gl-row-open"]').map((a) => a.getAttribute('href'))).toEqual([
      '/greenlight/p1',
      // CH-007 F6: every row opens the one pipeline page, even for someone on the project.
      '/greenlight/p2',
    ])
    expect($('[data-test="gl-row-p1"]')?.textContent).toContain('Film · Drama')
    expect($('[data-test="gl-row-p2"]')?.textContent).toContain('Gut-check and sign-off')
    await expectNoA11yViolations(wrapper.element as HTMLElement)

    // The filters ask the API again with the stage and the status.
    const stage = $('[data-test="gl-filter-stage"]') as HTMLSelectElement
    stage.value = 'committee'
    stage.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(api.v1GreenlightIndex).toHaveBeenLastCalledWith({ stage: 'committee' })
    const status = $('[data-test="gl-filter-status"]') as HTMLSelectElement
    status.value = 'passed'
    status.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(api.v1GreenlightIndex).toHaveBeenLastCalledWith({ stage: 'committee', status: 'passed' })
  })

  it('empty, filtered empty and error states', async () => {
    vi.mocked(api.v1GreenlightIndex).mockResolvedValueOnce(reply(200, { data: [] }))
    mountUi(GreenlightListPage)
    await flushPromises()
    expect($('[data-test="gl-list-empty"] h2')?.textContent).toBe('No project is in greenlight yet')
    vi.mocked(api.v1GreenlightIndex).mockResolvedValueOnce(reply(200, { data: [] }))
    const status = $('[data-test="gl-filter-status"]') as HTMLSelectElement
    status.value = 'greenlit'
    status.dispatchEvent(new Event('change'))
    await flushPromises()
    expect($('[data-test="table-empty"]')?.textContent?.trim()).toBe(
      'No project matches these filters.',
    )
    vi.mocked(api.v1GreenlightIndex).mockResolvedValueOnce(reply(500, {}))
    status.value = 'open'
    status.dispatchEvent(new Event('change'))
    await flushPromises()
    expect($('[data-test="gl-list-error"]')?.textContent?.trim()).toBe(
      'The greenlight projects could not be loaded.',
    )
  })
})

describe('GreenlightPipelinePage', () => {
  it("shows the project's title, format and genre only, and the pipeline (C1)", async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(
      ok(answer(pipeline({ stage: 'committee' }), { run: false, openProject: false })),
    )
    const r = router()
    await r.push(`/greenlight/${PROJECT_ID}`)
    const wrapper = mountUi(
      { render: () => h(RouterView) },
      { global: { plugins: [createAppI18n('en'), r] } },
    )
    await flushPromises()
    expect($('h1')?.textContent).toBe('Costa Norte')
    expect($('[data-test="gl-page-facts"]')?.textContent).toBe('Film · Drama')
    expect($('[data-test="gl-pipeline"]')).not.toBeNull()
    expect($('[data-test="gl-page-open-project"]')).toBeNull()
    // Nothing else of the project: no tabs, no budget, no documents.
    expect($('[role="tablist"]')).toBeNull()
    await expectNoA11yViolations(wrapper.element as HTMLElement)
  })

  it('X8b: "Cancel greenlight" only when the API offers it; confirmed, it is removed and the project opens', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(pipeline())))
    const r = router()
    await r.push(`/greenlight/${PROJECT_ID}`)
    mountUi(
      { render: () => h('div', [h(RouterView), h(PmConfirm)]) },
      { global: { plugins: [createAppI18n('en'), r] } },
    )
    await flushPromises()
    expect($('[data-test="gl-cancel"]')).toBeNull()

    vi.mocked(api.v1GreenlightShow).mockResolvedValue(
      ok(answer(pipeline({ stage: 'submission' }), { cancel: true })),
    )
    await r.push('/greenlight')
    await r.push(`/greenlight/${PROJECT_ID}`)
    await flushPromises()
    $('[data-test="gl-cancel"]')!.click()
    await flushPromises()
    expect(document.body.textContent).toContain(
      'The greenlight process for Costa Norte is removed.',
    )
    $('[data-test="confirm-cancel"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightCancel).not.toHaveBeenCalled()
    vi.mocked(api.v1GreenlightCancel).mockResolvedValue(reply(200, { data: answer(null) }))
    $('[data-test="gl-cancel"]')!.click()
    await flushPromises()
    $('[data-test="confirm-ok"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightCancel).toHaveBeenCalledWith(PROJECT_ID)
    expect(r.currentRoute.value.name).toBe('project')
  })

  it('links to the project for someone who may open it', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(pipeline())))
    const r = router()
    await r.push(`/greenlight/${PROJECT_ID}`)
    mountUi({ render: () => h(RouterView) }, { global: { plugins: [createAppI18n('en'), r] } })
    await flushPromises()
    // CH-007 F6: the project page itself (it has no Greenlight tab any more).
    expect($('[data-test="gl-page-open-project"]')?.getAttribute('href')).toBe(
      `/projects/${PROJECT_ID}`,
    )
  })

  it('a pipeline the person may not view: not available', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(reply(404, {}))
    const r = router()
    await r.push(`/greenlight/${PROJECT_ID}`)
    mountUi({ render: () => h(RouterView) }, { global: { plugins: [createAppI18n('en'), r] } })
    await flushPromises()
    expect($('[data-test="gl-missing"]')).not.toBeNull()
    expect($('[data-test="gl-page-facts"]')).toBeNull()
  })
})
