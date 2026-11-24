<script setup lang="ts">
import { inject } from 'vue'

import { pageHeaderTargetKey } from './page-header'

/*
 * Page title, badge, count and actions (the prototype's topbar, lines 79-89). Inside the app
 * shell it renders into the shell's header bar; elsewhere (tests, the gallery) in place.
 */
defineProps<{ title: string; count?: string }>()
const target = inject(pageHeaderTargetKey, null)
</script>

<template>
  <Teleport :to="target ? `#${target}` : 'body'" :disabled="!target" defer>
    <div class="pm-page-header">
      <h1 class="pm-page-header__title">{{ title }}</h1>
      <slot name="badge" />
      <span v-if="count" class="pm-page-header__count">{{ count }}</span>
      <span class="pm-page-header__spacer" />
      <div v-if="$slots.actions" class="pm-page-header__actions"><slot name="actions" /></div>
    </div>
  </Teleport>
</template>

<style scoped>
.pm-page-header {
  display: flex;
  flex: 1;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--sp-5);
  min-width: 0;
}
/* CH-001 part 4: the title in H2 (22/28, 600); the count as a neutral chip in Inter. */
.pm-page-header__title {
  overflow: hidden;
  font-size: var(--fs-2xl);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.pm-page-header__count {
  padding: var(--sp-1) var(--sp-3);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.pm-page-header__spacer {
  flex: 1;
}
.pm-page-header__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  /* F2: one row on phones: the title shrinks with an ellipsis, never wraps around the menu
     button; the badge and count move out (the role is in the sidebar's user row); actions stay
     compact at the right. */
  .pm-page-header {
    flex-wrap: nowrap;
    gap: var(--sp-3);
  }
  .pm-page-header__title {
    flex: 1;
    min-width: 0;
    font-size: var(--fs-input);
  }
  .pm-page-header :deep(.pm-badge),
  .pm-page-header__count,
  .pm-page-header__spacer {
    display: none;
  }
  .pm-page-header__actions {
    flex: none;
    flex-wrap: nowrap;
  }
  .pm-page-header__actions :deep(.pm-button) {
    min-height: var(--control-h-sm);
    padding: var(--sp-2) var(--sp-4);
  }
}
</style>
