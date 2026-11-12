<script setup lang="ts">
import { computed } from 'vue'
import { CircleCheck, Info, TriangleAlert } from '@lucide/vue'

import PmIcon from './PmIcon.vue'

// Inline banner (prototype .banner, lines 688-692). Errors and warnings are alerts; others status.
const props = withDefaults(defineProps<{ tone?: 'info' | 'ok' | 'warn' | 'error' }>(), {
  tone: 'info',
})
const role = computed(() => (props.tone === 'error' || props.tone === 'warn' ? 'alert' : 'status'))
const icon = computed(
  () => ({ info: Info, ok: CircleCheck, warn: TriangleAlert, error: TriangleAlert })[props.tone],
)
</script>

<template>
  <div class="pm-notice" :class="`pm-notice--${tone}`" :role="role">
    <PmIcon :icon="icon" class="pm-notice__icon" />
    <div class="pm-notice__body"><slot /></div>
  </div>
</template>

<style scoped>
.pm-notice {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-4);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) solid var(--info-line);
  border-radius: var(--r);
  background: var(--info-glow);
  font-size: var(--fs-md);
}
.pm-notice__icon {
  margin-top: var(--sp-1);
  color: var(--info-text);
}
.pm-notice__body {
  flex: 1;
  min-width: 0;
}
.pm-notice--ok {
  border-color: var(--ok-line);
  background: var(--ok-glow);
}
.pm-notice--ok .pm-notice__icon {
  color: var(--ok);
}
.pm-notice--warn {
  border-color: var(--warn-line);
  background: var(--warn-glow);
}
.pm-notice--warn .pm-notice__icon {
  color: var(--warn);
}
.pm-notice--error {
  border-color: var(--red-line);
  background: var(--red-glow);
}
.pm-notice--error .pm-notice__icon {
  color: var(--danger-text);
}
</style>
