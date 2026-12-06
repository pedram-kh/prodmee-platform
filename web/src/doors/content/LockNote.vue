<script setup lang="ts">
import { Lock } from '@lucide/vue'

import { PmIcon } from '@/shared/design-system'

/*
 * P4 run 2: the lock banner (prototype .dl-lock, N797–799): the accent tint and line with a lock,
 * for "under option" on a story's page and the exclusive offer in a deal room.
 */
</script>

<template>
  <div class="lock" role="status">
    <PmIcon :icon="Lock" class="lock__icon" />
    <span><slot /></span>
  </div>
</template>

<style scoped>
.lock {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-3);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) solid var(--red-line);
  border-radius: var(--r-lg);
  background: var(--red-glow2);
  color: var(--red-text);
  font-size: var(--fs-sm);
  line-height: var(--lh-body);
}
.lock__icon {
  flex: none;
  margin-top: var(--sp-1);
}
</style>
