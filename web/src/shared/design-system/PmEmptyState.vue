<script setup lang="ts">
import type { Component } from 'vue'

import PmIcon from './PmIcon.vue'

// Empty state (prototype .empty-state, lines 622-625): icon, title, text, optional action.
withDefaults(
  defineProps<{ title: string; text?: string; icon?: Component; headingLevel?: 2 | 3 }>(),
  {
    text: undefined,
    icon: undefined,
    headingLevel: 2,
  },
)
</script>

<template>
  <div class="pm-empty">
    <PmIcon v-if="icon" :icon="icon" size="lg" class="pm-empty__icon" />
    <component :is="`h${headingLevel}`" class="pm-empty__title">{{ title }}</component>
    <p v-if="text" class="pm-empty__text">{{ text }}</p>
    <div v-if="$slots.default" class="pm-empty__action"><slot /></div>
  </div>
</template>

<style scoped>
.pm-empty {
  display: grid;
  justify-items: center;
  gap: var(--sp-3);
  padding: var(--sp-9) var(--sp-6);
  text-align: center;
}
.pm-empty__icon {
  width: var(--sp-9);
  height: var(--sp-9);
  color: var(--text3);
  stroke-width: 1.5;
}
.pm-empty__title {
  font-size: var(--fs-xl);
  font-weight: var(--fw-bold);
}
.pm-empty__text {
  max-width: var(--dialog-w-sm);
  color: var(--text2);
}
.pm-empty__action {
  margin-top: var(--sp-3);
}
</style>
