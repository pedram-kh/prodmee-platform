<script setup lang="ts" generic="Row extends Record<string, unknown>">
/*
 * A real <table> (the prototype's .su-table look, lines 383-407). Each cell carries its column
 * label, so at phone width the rows stack into labelled blocks. Cell slots: #cell-<key>.
 *
 * `empty` is the message for a table with no rows, shown only then (P1-07 walk F3: an "empty"
 * slot rendered under tables that had rows). With no rows and no message, the table shows its
 * headers alone.
 */
export interface Column {
  key: string
  label: string
}

import { Comment, Fragment, Text, useSlots, type VNode } from 'vue'

defineProps<{
  columns: Column[]
  rows: Row[]
  rowKey: (row: Row) => string
  caption: string
  captionVisible?: boolean
  rowTest?: (row: Row) => string
  empty?: string
}>()

const slots = useSlots()

function hasContent(nodes: VNode[]): boolean {
  return nodes.some((node) => {
    if (node.type === Comment) return false
    if (node.type === Text) return String(node.children ?? '').trim() !== ''
    if (node.type === Fragment) return hasContent((node.children as VNode[] | null) ?? [])
    return true
  })
}

/**
 * F3: whether a cell renders anything. An empty cell (for example the actions of your own row)
 * is marked, so the stacked phone layout shows no label for it.
 */
function isEmpty(row: Row, key: string): boolean {
  const slot = slots[`cell-${key}`]
  if (slot) return !hasContent(slot({ row }))
  const value = row[key]
  return value === null || value === undefined || String(value) === ''
}
</script>

<template>
  <div class="pm-table">
    <table>
      <caption :class="{ 'visually-hidden': !captionVisible }">
        {{
          caption
        }}
      </caption>
      <thead>
        <tr>
          <th v-for="c in columns" :key="c.key" scope="col">{{ c.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="rowKey(row)" :data-test="rowTest ? rowTest(row) : undefined">
          <td
            v-for="c in columns"
            :key="c.key"
            :data-label="c.label"
            :data-empty="isEmpty(row, c.key) ? 'true' : undefined"
          >
            <slot :name="`cell-${c.key}`" :row="row">{{ row[c.key] }}</slot>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="rows.length === 0 && empty" class="pm-table__empty" data-test="table-empty">
      {{ empty }}
    </p>
  </div>
</template>

<style scoped>
/*
 * CH-001 part 4 (DESIGN-SYSTEM.md §6): inside a card; the header 34 high in Caption strong; 1px row
 * dividers; a hovered row on the raised fill; no zebra.
 */
.pm-table {
  overflow-x: auto;
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.pm-table__empty {
  margin: 0;
  padding: var(--sp-4) var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-md);
}
table {
  width: 100%;
  border-collapse: collapse;
}
caption {
  padding: var(--sp-4) var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  text-align: left;
}
th {
  height: var(--table-head-h);
  padding: 0 var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  text-align: left;
}
td {
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
  vertical-align: middle;
}
tbody tr {
  transition: background var(--t-fast);
}
tbody tr:hover {
  background: var(--card2);
}
tbody tr:last-child td {
  border-bottom: 0;
}
@media (max-width: 760px) {
  thead {
    display: none;
  }
  table,
  tbody,
  tr,
  td {
    display: block;
  }
  tr {
    padding: var(--sp-3) 0;
    border-bottom: var(--hairline) solid var(--border);
  }
  td {
    padding: var(--sp-1) var(--sp-5);
    border: 0;
  }
  /* F3: a cell with no content shows no label at all. */
  td[data-empty='true'] {
    display: none;
  }
  td::before {
    content: attr(data-label);
    display: block;
    color: var(--text2);
    font-size: var(--fs-xs);
    font-weight: var(--fw-medium);
  }
}
</style>
