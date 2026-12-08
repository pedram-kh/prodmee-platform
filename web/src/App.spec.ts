import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import App from './App.vue'

vi.mock('@/api/generated/prodmee', () => ({}))

describe('App', () => {
  it('applies the account language on any page, not only home', async () => {
    setActivePinia(createPinia())
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/members', component: { template: '<p>{{ $t(`members.title`) }}</p>' } }],
    })
    await router.push('/members')
    const i18n = createAppI18n('en')
    const wrapper = mount(App, { global: { plugins: [i18n, router] } })

    useAuthStore().user = {
      id: 'u',
      email: 'ana@example.test',
      name: 'Ana',
      accountName: 'Ana',
      locale: 'es',
      platformRole: 'none',
      timeZone: null,
      writer: null,
      contentEnabled: true,
    }
    await flushPromises()

    expect(wrapper.text()).toBe('Miembros')
    expect(document.documentElement.lang).toBe('es')
  })
})
