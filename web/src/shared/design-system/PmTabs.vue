<script setup lang="ts">
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'

/*
 * Tabs with ARIA tab semantics (Reka UI: arrow keys, Home/End), styled as the prototype's pill
 * row (.pill-row / .pill.on, lines 657-663). Panels are slots named #<value>.
 */
export interface Tab {
  value: string
  label: string
}

const model = defineModel<string>({ required: true })
defineProps<{ tabs: Tab[]; label: string }>()
</script>

<template>
  <TabsRoot v-model="model" class="pm-tabs">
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
</style>
