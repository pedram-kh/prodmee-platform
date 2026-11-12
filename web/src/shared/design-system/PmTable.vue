<script setup lang="ts" generic="Row extends Record<string, unknown>">
/*
 * A real <table> (the prototype's .su-table look, lines 383-407). Each cell carries its column
 * label, so at phone width the rows stack into labelled blocks. Cell slots: #cell-<key>.
 */
export interface Column {
  key: string
  label: string
}

defineProps<{
  columns: Column[]
  rows: Row[]
  rowKey: (row: Row) => string
  caption: string
  captionVisible?: boolean
  rowTest?: (row: Row) => string
}>()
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
          <td v-for="c in columns" :key="c.key" :data-label="c.label">
            <slot :name="`cell-${c.key}`" :row="row">{{ row[c.key] }}</slot>
          </td>
        </tr>
      </tbody>
    </table>
    <slot name="empty" />
  </div>
</template>

<style scoped>
.pm-table {
  overflow-x: auto;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: var(--card);
}
table {
  width: 100%;
  border-collapse: collapse;
}
caption {
  padding: var(--sp-4) var(--sp-5);
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
  text-align: left;
  text-transform: uppercase;
}
th {
  padding: var(--sp-3) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border2);
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
  text-align: left;
  text-transform: uppercase;
}
td {
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
  vertical-align: middle;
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
    border-bottom: var(--hairline) solid var(--border2);
  }
  td {
    padding: var(--sp-1) var(--sp-5);
    border: 0;
  }
  td::before {
    content: attr(data-label);
    display: block;
    color: var(--text3);
    font-family: var(--font-mono);
    font-size: var(--fs-label);
    letter-spacing: var(--ls-label);
    text-transform: uppercase;
  }
}
</style>
