<script setup lang="ts">
import { toRef } from 'vue'

import { provideTabRefresh } from './tabRefresh'

/* CH-001 part 5 (C1): one tab's panel; its sections reload when `signal` changes. */
const props = defineProps<{ signal: number }>()
provideTabRefresh(toRef(props, 'signal'))
</script>

<template>
  <div class="project-tab"><slot /></div>
</template>

<style scoped>
.project-tab {
  display: grid;
  gap: var(--sp-6);
  min-width: 0;
}
</style>
