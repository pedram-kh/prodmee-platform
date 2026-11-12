import { describe, expect, it } from 'vitest'
import { Inbox } from '@lucide/vue'
import { flushPromises } from '@vue/test-utils'
import { h } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmAvatar from './PmAvatar.vue'
import PmBadge from './PmBadge.vue'
import PmCard from './PmCard.vue'
import PmEmptyState from './PmEmptyState.vue'
import PmPageHeader from './PmPageHeader.vue'
import PmSkeleton from './PmSkeleton.vue'
import PmSpinner from './PmSpinner.vue'
import { pageHeaderTargetKey } from './page-header'

describe('display components', () => {
  it('PmCard, PmBadge, PmAvatar, PmEmptyState, PmSpinner, PmSkeleton render their slots and labels', async () => {
    const wrapper = mountUi(
      {
        render: () =>
          h('main', [
            h(PmCard, null, {
              header: () => h('h2', 'Card title'),
              default: () => h('p', 'Body'),
              footer: () => 'Foot',
            }),
            h(PmBadge, { tone: 'red', dot: true }, () => 'Owner'),
            h(PmAvatar, { name: 'ana  maría garcía' }),
            h(PmEmptyState, { title: 'Nothing here', text: 'Invite someone', icon: Inbox }, () =>
              h('button', 'Invite'),
            ),
            h(PmSpinner),
            h(PmSkeleton, { lines: 2 }),
          ]),
      },
      {},
      'es',
    )

    expect(wrapper.get('.pm-card').text()).toContain('Card title')
    expect(wrapper.get('.pm-badge').text()).toBe('Owner')
    expect(wrapper.get('.pm-avatar').text()).toBe('AM')
    expect(wrapper.get('.pm-avatar').attributes('aria-hidden')).toBe('true')
    expect(wrapper.get('h2.pm-empty__title').text()).toBe('Nothing here')
    expect(wrapper.get('[role="status"]').text()).toBe('Cargando…')
    expect(wrapper.findAll('.pm-skeleton__line')).toHaveLength(2)
    await expectNoA11yViolations(document.body)
  })

  it('PmPageHeader renders title, count and actions in place, or into the shell header', async () => {
    const inline = mountUi(PmPageHeader, {
      props: { title: 'Team', count: '3' },
      slots: { actions: '<button>Invite</button>' },
    })
    await flushPromises()
    expect(inline.get('h1').text()).toBe('Team')
    expect(inline.text()).toContain('3')

    const bar = document.createElement('div')
    bar.id = 'shell-header'
    document.body.appendChild(bar)
    mountUi(PmPageHeader, {
      props: { title: 'Home' },
      global: { provide: { [pageHeaderTargetKey as symbol]: 'shell-header' } },
    })
    await flushPromises()
    expect(bar.querySelector('h1')?.textContent).toBe('Home')
  })
})
