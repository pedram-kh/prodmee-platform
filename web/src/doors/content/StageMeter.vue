<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { STAGE_PERCENT, type Stage } from './content'

/*
 * P4: the production stage's completion meter (prototype completionMeter, N4787–4793): a bar in the
 * accent, its percentage and, in the compact form, the stage's name. Announced as one progress bar
 * ("Packaged · 44% complete").
 */
const props = withDefaults(defineProps<{ stage: string; percent?: number; compact?: boolean }>(), {
  percent: undefined,
  compact: false,
})
const { t } = useI18n()
const value = computed(() => props.percent ?? STAGE_PERCENT[props.stage as Stage] ?? 0)
const label = computed(() =>
  t('content.meter', { stage: t(`content.stages.${props.stage}`), percent: value.value }),
)
</script>

<template>
  <div class="meter" :class="{ 'meter--compact': compact }" data-test="stage-meter">
    <span
      class="meter__bar"
      role="progressbar"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-valuenow="value"
      :aria-label="label"
      ><span class="meter__fill" :style="{ '--pm-fill': `${value}%` }"
    /></span>
    <span class="meter__pct" aria-hidden="true">{{ value }}%</span>
    <span v-if="compact" class="meter__stage" aria-hidden="true">{{
      t(`content.stages.${stage}`)
    }}</span>
  </div>
  <p v-if="!compact" class="meter__text" data-test="stage-meter-text">{{ label }}</p>
</template>

<style scoped>
.meter {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
}
.meter__bar {
  flex: 1;
  height: var(--progress-h);
  overflow: hidden;
  border-radius: var(--r-pill);
  background: var(--border);
}
.meter--compact .meter__bar {
  height: var(--card-progress-h);
}
.meter__fill {
  display: block;
  width: var(--pm-fill);
  height: 100%;
  background: var(--red);
}
.meter__pct {
  flex: none;
  color: var(--text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-semibold);
  font-variant-numeric: tabular-nums;
}
.meter__stage {
  flex: none;
  max-width: 50%;
  overflow: hidden;
  color: var(--text3);
  font-size: var(--fs-xs);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.meter__text {
  margin: var(--sp-2) 0 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
</style>
