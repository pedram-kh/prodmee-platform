<script setup lang="ts">
import { ArrowLeftRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { PmIcon } from '@/shared/design-system'
import type { Door } from './useDoors'

/*
 * Door switch (prototype .sb-doorswitch, line 896). Shows only doors the user has, and nothing
 * at all with fewer than two: a switch to nowhere would be a dead control (D5).
 */
const props = defineProps<{ doors: Door[]; current: Door }>()
const { t } = useI18n()
</script>

<template>
  <nav
    v-if="props.doors.length > 1"
    class="doors"
    :aria-label="t('shell.doors.label')"
    data-test="door-switcher"
  >
    <button
      v-for="door in props.doors.filter((d) => d !== props.current)"
      :key="door"
      type="button"
      class="doors__item"
    >
      <PmIcon :icon="ArrowLeftRight" size="sm" />
      {{ t('shell.doors.switchTo', { door: t(`shell.doors.${door}`) }) }}
    </button>
  </nav>
</template>

<style scoped>
.doors {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-3);
}
.doors__item {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-lg);
  background: transparent;
  color: var(--text2);
  font-size: var(--fs-sm);
  cursor: pointer;
}
.doors__item:hover {
  border-color: var(--red);
  color: var(--text);
}
</style>
