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
import { mountUi } from '@/test/mount'
import { useCompanyStore } from '@/shared/company/companyStore'
import ProjectPage from '@/doors/slate/ProjectPage.vue'
import { detail } from '@/doors/slate/fixtures'
import { answer, ok, pipeline } from './fixtures'

/*
 * P3 A7 (P8 = A, C4): the project page's last tab, Greenlight, for the project's own company only,
 * with the pipeline's status pill; nothing of the other tabs moves.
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
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const meta = JSON.parse(
  readFileSync(resolve(process.cwd(), '../contracts/slate-meta.json'), 'utf8'),
)
const $$ = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]

async function openProject(project: ReturnType<typeof detail>, tab?: string) {
  vi.mocked(api.v1ProjectsShow).mockResolvedValue(reply(200, { data: project }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/projects/:projectId', name: 'project', component: ProjectPage },
      ...['project-edit', 'slate-board', 'projects'].map((name) => ({
        path: `/${name}/:projectId?`,
        name,
        component: { render: () => null },
      })),
      { path: '/:any(.*)*', name: 'other', component: { render: () => null } },
    ],
  })
  await router.push({ path: `/projects/${project.id}`, query: tab ? { tab } : {} })
  mountUi({ render: () => h(RouterView) }, { global: { plugins: [createAppI18n('en'), router] } })
  await flushPromises()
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

describe('the Greenlight tab on the project page', () => {
  it('is the last tab for the own company, with the status pill; the other tabs are unchanged', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(pipeline({ stage: 'initial' }))))
    await openProject(detail())
    const tabs = $$('[role="tab"]').map((x) => x.dataset.test)
    expect(tabs[tabs.length - 1]).toBe('tab-greenlight')
    expect(tabs.slice(0, 3)).toEqual(['tab-overview', 'tab-people', 'tab-documents'])
    expect($$('[data-test="tab-status-greenlight"]').map((x) => x.textContent?.trim())).toEqual([
      'In progress',
    ])
  })

  it('opens with ?tab=greenlight and shows the pipeline', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(answer(null, { start: true })))
    await openProject(detail(), 'greenlight')
    // "Share with client" stays the page's one primary: the pipeline's own action is Soft here.
    expect(document.querySelector('[data-test="gl-start"]')?.className).toContain('pm-button--soft')
    // Not started: no pill on the tab.
    expect(document.querySelector('[data-test="tab-status-greenlight"]')).toBeNull()
  })

  it.each(['external', 'partner_read'] as const)(
    'an %s never sees it, and the pipeline is not asked for',
    async (audience) => {
      await openProject(detail({ audience }))
      expect(document.querySelector('[data-test="tab-overview"]')).not.toBeNull()
      expect(document.querySelector('[data-test="tab-greenlight"]')).toBeNull()
      expect(api.v1GreenlightShow).not.toHaveBeenCalled()
    },
  )
})
