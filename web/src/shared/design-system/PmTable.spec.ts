import { describe, expect, it } from 'vitest'
import { h, type Component } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmTable from './PmTable.vue'

describe('PmTable', () => {
  it('renders headers with scope and labels each cell for the stacked layout', async () => {
    const rows = [
      { id: '1', name: 'Ana', role: 'owner' },
      { id: '2', name: 'Ben', role: 'member' },
    ]
    const wrapper = mountUi({
      render: () =>
        h(
          PmTable as Component,
          {
            caption: 'Members',
            columns: [
              { key: 'name', label: 'Name' },
              { key: 'role', label: 'Role' },
            ],
            rows,
            rowKey: (r: { id: string }) => r.id,
          },
          {
            'cell-role': ({ row }: { row: { role: string } }) =>
              h('strong', row.role.toUpperCase()),
          },
        ),
    })

    expect(wrapper.findAll('th').map((th) => [th.text(), th.attributes('scope')])).toEqual([
      ['Name', 'col'],
      ['Role', 'col'],
    ])
    expect(wrapper.get('caption').text()).toBe('Members')
    const cells = wrapper.findAll('tbody td')
    expect(cells.map((td) => td.attributes('data-label'))).toEqual(['Name', 'Role', 'Name', 'Role'])
    expect(cells[1]?.text()).toBe('OWNER')
    await expectNoA11yViolations(document.body)
  })

  it('a cell whose slot renders nothing is empty, so the stacked layout shows no label for it', () => {
    const wrapper = mountUi({
      render: () =>
        h(
          PmTable as Component,
          {
            caption: 'Members',
            columns: [
              { key: 'name', label: 'Name' },
              { key: 'actions', label: 'Actions' },
            ],
            rows: [{ id: '1', name: 'Ana' }],
            rowKey: (r: { id: string }) => r.id,
          },
          { 'cell-actions': () => null },
        ),
    })
    const cells = wrapper.findAll('tbody td')
    expect(cells[0]?.attributes('data-empty')).toBeUndefined()
    expect(cells[1]?.attributes('data-empty')).toBe('true')
  })
})
