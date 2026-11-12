// Mounting helper for component specs: i18n (en or es) and a memory router, attached to the
// document so focus and portals behave as in the browser.
import { mount, type ComponentMountingOptions } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { Component } from 'vue'

import { createAppI18n, type AppLocale } from '@/i18n'

export function testRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:any(.*)*', component: { render: () => null } }],
  })
}

export function mountUi<C extends Component>(
  component: C,
  options: ComponentMountingOptions<C> = {},
  locale: AppLocale = 'en',
) {
  const host = document.createElement('div')
  document.body.appendChild(host)
  return mount(component, {
    attachTo: host,
    ...options,
    global: { plugins: [createAppI18n(locale), testRouter()], ...(options.global ?? {}) },
  } as ComponentMountingOptions<C>)
}
