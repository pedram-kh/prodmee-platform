<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { PmButton } from '@/shared/design-system'

/*
 * The filter bar's frame (prototype filterBar, 2376-2401; P2-01 walk F3), shared by the project
 * Board and list (ProjectFilterBar) and the sales pipeline (P2-04 walk F3): the controls side by
 * side in one row (wrapping when they do not fit), then Clear and "N shown" at the end. The
 * controls come in the slot and style themselves (one control height, each as wide as its content).
 */
withDefaults(defineProps<{ shown: number; testPrefix?: string }>(), { testPrefix: 'filter' })
const emit = defineEmits<{ clear: [] }>()
const { t } = useI18n()
</script>

<template>
  <div class="filters" role="search">
    <slot />
    <PmButton
      variant="ghost"
      class="filters__clear"
      :data-test="`${testPrefix}-clear`"
      @click="emit('clear')"
      >{{ t('slate.filters.clear') }}</PmButton
    >
    <span class="filters__shown" :data-test="`${testPrefix}-shown`">{{
      t('slate.filters.shown', { count: shown }, shown)
    }}</span>
  </div>
</template>

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
}
/* P2-05 walk F1: a ghost button needs little side padding to read as one. */
.filters__clear {
  padding-inline: var(--sp-3);
}
/* CH-001 part 3: "N shown" at the far right, in Inter (the code font is for codes and IDs only). */
.filters__shown {
  margin-left: auto;
  color: var(--text3);
  font-size: var(--fs-xs);
  white-space: nowrap;
}
</style>
