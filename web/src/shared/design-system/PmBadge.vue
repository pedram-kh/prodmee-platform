<script setup lang="ts">
// Mono pill (prototype .badge and role pills, lines 82-86, 602), with tone and optional dot.
withDefaults(defineProps<{ tone?: 'neutral' | 'red' | 'ok' | 'info' | 'warn'; dot?: boolean }>(), {
  tone: 'neutral',
  dot: false,
})
</script>

<template>
  <span class="pm-badge" :class="`pm-badge--${tone}`">
    <span v-if="dot" class="pm-badge__dot" aria-hidden="true" />
    <slot />
  </span>
</template>

<style scoped>
.pm-badge {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  padding: var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  color: var(--text2);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
  line-height: var(--lh-tight);
  text-transform: uppercase;
  white-space: nowrap;
}
.pm-badge__dot {
  width: var(--sp-2);
  height: var(--sp-2);
  border-radius: var(--r-round);
  background: currentcolor;
}
.pm-badge--red {
  border-color: var(--red-line);
  background: var(--red-glow);
  color: var(--red-text);
}
.pm-badge--ok {
  border-color: var(--ok-line);
  background: var(--ok-glow);
  color: var(--ok);
}
.pm-badge--info {
  border-color: var(--info-line);
  background: var(--info-glow);
  color: var(--info-text);
}
.pm-badge--warn {
  border-color: var(--warn-line);
  background: var(--warn-glow);
  color: var(--warn);
}
</style>
