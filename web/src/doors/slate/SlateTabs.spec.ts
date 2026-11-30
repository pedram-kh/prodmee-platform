import { describe, expect, it } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import { createAppI18n } from '@/i18n'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SlateTabs from './SlateTabs.vue'

/*
 * CH-007 F4 (Pedram 2026-11-30): the Slate page's tabs Board | List | Greenlight. Each keeps its own
 * address; the current one is marked for screen readers. Board and Greenlight for owners, admins
 * and members (the old menu's rule); an external sees List only.
 */
async function mounted(
  path: string,
  role: 'owner' | 'member' | 'external',
  lang: 'en' | 'es' = 'en',
) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const company = useCompanyStore()
  company.companies = [{ id: 'acme', name: 'Acme', role } as never]
  company.activeId = 'acme'
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:any(.*)*', component: { render: () => null } }],
  })
  await router.push(path)
  const wrapper = mountUi(SlateTabs, { global: { plugins: [pinia, createAppI18n(lang), router] } })
  return { wrapper, router }
}
const tabs = (w: Awaited<ReturnType<typeof mounted>>['wrapper']) =>
  w.findAll('a').map((a) => [a.text(), a.attributes('href'), a.attributes('aria-current') ?? ''])

describe('SlateTabs (CH-007 F4)', () => {
  it('shows Board, List and Greenlight to the company, each with its own address', async () => {
    for (const role of ['owner', 'member'] as const) {
      const { wrapper } = await mounted('/slate', role)
      expect(tabs(wrapper)).toEqual([
        ['Board', '/slate', 'page'],
        ['List', '/projects', ''],
        ['Greenlight', '/greenlight', ''],
      ])
      expect(wrapper.get('nav').attributes('aria-label')).toBe('Slate')
      await expectNoA11yViolations(wrapper.element as HTMLElement)
      wrapper.unmount()
    }
  })

  it('marks the tab of the page: the list, a project, the greenlight list and a pipeline', async () => {
    for (const [path, current] of [
      ['/projects', 'List'],
      ['/projects?archived=1', 'List'],
      ['/greenlight', 'Greenlight'],
      ['/greenlight/p1', 'Greenlight'],
    ] as const) {
      const { wrapper } = await mounted(path, 'admin' as never)
      expect(wrapper.get('[aria-current="page"]').text()).toBe(current)
      wrapper.unmount()
    }
  })

  it('shows an external the List only', async () => {
    const { wrapper } = await mounted('/projects', 'external')
    expect(tabs(wrapper)).toEqual([['List', '/projects', 'page']])
  })

  it('speaks Spanish', async () => {
    const { wrapper } = await mounted('/slate', 'owner', 'es')
    expect(wrapper.findAll('a').map((a) => a.text())).toEqual(['Tablero', 'Lista', 'Luz verde'])
  })
})
