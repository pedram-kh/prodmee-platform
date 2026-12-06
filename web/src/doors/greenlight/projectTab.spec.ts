import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { PmConfirm } from '@/shared/design-system'
import { mountUi } from '@/test/mount'
import { useCompanyStore } from '@/shared/company/companyStore'
import ProjectPage from '@/doors/slate/ProjectPage.vue'
import { detail } from '@/doors/slate/fixtures'
import { answer, ok, pipeline } from './fixtures'

/*
 * CH-007 F6 (Pedram 2026-11-30; prototype L2478–L2480): Greenlight is not a project tab (it was
 * P3 A7's last tab). The header tools carry "Start greenlight" (none yet, for those who may start
 * one) or the status as a pill-button to the pipeline page; for the project's own company only.
 * Nothing starts by itself.
 */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1MeCompanies: vi.fn(),
  v1SlateMeta: vi.fn(),
  v1SlateOptionsIndex: vi.fn(),
  v1ProjectsShow: vi.fn(),
  v1ProjectsCommentsIndex: vi.fn(),
  v1ProjectsLinksIndex: vi.fn(),
  v1GreenlightShow: vi.fn(),
  v1GreenlightStart: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const meta = JSON.parse(
  readFileSync(resolve(process.cwd(), '../contracts/slate-meta.json'), 'utf8'),
)
const all = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]

async function openProject(project: ReturnType<typeof detail>, tab?: string) {
  vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(200, { data: project }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/projects/:projectId', name: 'project', component: ProjectPage },
      {
        path: '/greenlight/:projectId',
        name: 'greenlight-pipeline',
        component: { render: () => null },
      },
      ...['project-edit', 'slate-board', 'projects'].map((name) => ({
        path: `/${name}/:projectId?`,
        name,
        component: { render: () => null },
      })),
      { path: '/:any(.*)*', name: 'other', component: { render: () => null } },
    ],
  })
  await router.push({ path: `/projects/${project.id}`, query: tab ? { tab } : {} })
  mountUi(
    { render: () => h('div', [h(RouterView), h(PmConfirm)]) },
    { global: { plugins: [createAppI18n('en'), router] } },
  )
  await flushPromises()
  return router
}

beforeEach(async () => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany(ACME)
  vi.clearAllMocks()
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role: 'owner', logo: null }] }),
  )
  await useCompanyStore().load()
  vi.mocked(api.v1SlateMeta).mockResolvedValue(reply(200, { data: meta }))
  vi.mocked(api.v1SlateOptionsIndex).mockResolvedValue(
    reply(200, { data: { formats: [], genres: [] } }),
  )
  vi.mocked(api.v1ProjectsCommentsIndex).mockResolvedValue(
    reply(200, { data: [], meta: { nextCursor: null } }),
  )
})

describe('the Greenlight button on the project page (CH-007 F6)', () => {
  it('shows the status as a pill-button to the pipeline page; there is no Greenlight tab', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(pipeline({ stage: 'initial' }))))
    await openProject(detail())
    const tabs = all('[role="tab"]').map((x) => x.dataset.test)
    expect(tabs).not.toContain('tab-greenlight')
    expect(tabs.slice(0, 3)).toEqual(['tab-overview', 'tab-people', 'tab-documents'])
    const pill = document.querySelector<HTMLAnchorElement>('[data-test="project-greenlight"]')!
    expect(pill.getAttribute('href')).toBe(`/greenlight/${detail().id}`)
    expect(pill.getAttribute('aria-label')).toBe('Greenlight: In progress. Open the pipeline')
    // CH-009 F10: the pill names itself.
    expect(pill.textContent?.trim()).toBe('Greenlight · In progress')
    // In the header tools, right after Back and before Edit (the prototype's order).
    const tools = all(
      '[data-test="project-back"], [data-test="project-greenlight"], [data-test="project-edit"]',
    )
    expect(tools.map((x) => x.dataset.test)).toEqual([
      'project-back',
      'project-greenlight',
      'project-edit',
    ])
    expect(document.querySelector('[data-test="project-greenlight-start"]')).toBeNull()
  })

  it('on a phone sits whole in the header card beside the stage, not in the top bar (TD-073)', async () => {
    const matchMedia = vi.fn().mockReturnValue({
      matches: true,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    })
    vi.stubGlobal('matchMedia', matchMedia)
    try {
      vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(null, { start: true })))
      await openProject(detail())
      const start = document.querySelector<HTMLElement>('[data-test="project-greenlight-start"]')!
      expect(start.closest('[data-test="project-hero"]')).not.toBeNull()
      expect(start.closest('.pm-page-header')).toBeNull()
      expect(start.textContent?.trim()).toBe('Start greenlight')
      expect(document.querySelectorAll('[data-test="project-greenlight-start"]')).toHaveLength(1)
    } finally {
      vi.unstubAllGlobals()
    }
  })

  it('offers "Start greenlight" when none exists; it asks first (X8a), starts only on Start, then opens the page', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(null, { start: true })))
    const router = await openProject(detail())
    expect(api.v1GreenlightStart).not.toHaveBeenCalled()
    const start = document.querySelector<HTMLElement>('[data-test="project-greenlight-start"]')!
    expect(start.textContent?.trim()).toBe('Start greenlight')
    // "Share with client" stays the page's one primary.
    expect(start.className).toContain('pm-button--soft')
    vi.mocked(api.v1GreenlightStart).mockResolvedValue(reply(201, { data: {} }))
    // CH-011 X8a: the question names the project; Cancel creates nothing.
    start.click()
    await flushPromises()
    expect(document.body.textContent).toContain(
      `Start the greenlight process for ${answer(null).project.title}?`,
    )
    document.querySelector<HTMLElement>('[data-test="confirm-cancel"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightStart).not.toHaveBeenCalled()
    start.click()
    await flushPromises()
    expect(document.querySelector('[data-test="confirm-ok"]')!.textContent?.trim()).toBe('Start')
    document.querySelector<HTMLElement>('[data-test="confirm-ok"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightStart).toHaveBeenCalledWith(detail().id)
    expect(router.currentRoute.value.name).toBe('greenlight-pipeline')
  })

  it('shows nothing to someone who may not start one when none exists', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(null, { start: false })))
    await openProject(detail())
    expect(document.querySelector('[data-test="project-greenlight"]')).toBeNull()
    expect(document.querySelector('[data-test="project-greenlight-start"]')).toBeNull()
  })

  it('an old ?tab=greenlight link opens the pipeline page', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(pipeline({ stage: 'initial' }))))
    const router = await openProject(detail(), 'greenlight')
    expect(router.currentRoute.value.name).toBe('greenlight-pipeline')
    expect(router.currentRoute.value.params.projectId).toBe(detail().id)
  })

  it.each(['external', 'partner_read'] as const)(
    'an %s never sees it, and the pipeline is not asked for',
    async (audience) => {
      await openProject(detail({ audience }))
      expect(document.querySelector('[data-test="tab-overview"]')).not.toBeNull()
      expect(document.querySelector('[data-test="project-greenlight"]')).toBeNull()
      expect(document.querySelector('[data-test="project-greenlight-start"]')).toBeNull()
      expect(api.v1GreenlightShow).not.toHaveBeenCalled()
    },
  )
})
