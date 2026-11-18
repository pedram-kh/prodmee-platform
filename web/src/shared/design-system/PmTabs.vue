<script setup lang="ts">
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'

/*
 * Tabs with ARIA tab semantics (Reka UI: arrow keys, Home/End), styled as the prototype's pill
 * row (.pill-row / .pill.on, lines 657-663). Panels are slots named #<value>.
 * `fill` (P2-04 walk F2): the tabs take the rest of a page that fills the viewport, and the open
 * panel is a column that takes the height left under the tab row.
 */
export interface Tab {
  value: string
  label: string
}

const model = defineModel<string>({ required: true })
defineProps<{ tabs: Tab[]; label: string; fill?: boolean }>()
</script>

<template>
  <TabsRoot v-model="model" class="pm-tabs" :class="{ 'pm-tabs--fill': fill }">
    <TabsList class="pm-tabs__list" :aria-label="label">
      <TabsTrigger v-for="tab in tabs" :key="tab.value" :value="tab.value" class="pm-tabs__tab">
        {{ tab.label }}
      </TabsTrigger>
    </TabsList>
    <TabsContent v-for="tab in tabs" :key="tab.value" :value="tab.value" class="pm-tabs__panel">
      <slot :name="tab.value" />
    </TabsContent>
  </TabsRoot>
</template>

<style scoped>
.pm-tabs__list {
  display: inline-flex;
  flex-wrap: wrap;
  gap: var(--sp-1);
  padding: var(--sp-1);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card);
}
.pm-tabs__tab {
  padding: var(--sp-2) var(--sp-5);
  border: 0;
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
  cursor: pointer;
}
.pm-tabs__tab[data-state='active'] {
  background: var(--red);
  color: var(--on-red);
}
.pm-tabs__panel {
  padding-top: var(--sp-6);
}
.pm-tabs--fill {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  min-height: 0;
}
.pm-tabs--fill .pm-tabs__list {
  align-self: flex-start;
}
/* Not the hidden panels: `display` here would override their `hidden` and share out the height. */
.pm-tabs--fill .pm-tabs__panel:not([hidden]) {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  min-height: 0;
}
</style>
