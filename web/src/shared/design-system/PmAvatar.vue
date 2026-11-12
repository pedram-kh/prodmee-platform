<script setup lang="ts">
import { computed } from 'vue'

// Initials circle (prototype .avatar, lines 594-601). Decorative: the name is always next to it.
const props = withDefaults(
  defineProps<{ name: string; tone?: 'internal' | 'external'; size?: 'sm' | 'md' | 'lg' }>(),
  {
    tone: 'internal',
    size: 'md',
  },
)

const initials = computed(() =>
  props.name
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join(''),
)
</script>

<template>
  <span
    class="pm-avatar"
    :class="[`pm-avatar--${tone}`, `pm-avatar--${size}`]"
    aria-hidden="true"
    >{{ initials }}</span
  >
</template>

<style scoped>
.pm-avatar {
  display: inline-grid;
  flex: none;
  place-items: center;
  width: var(--avatar-md);
  height: var(--avatar-md);
  border-radius: var(--r-round);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
}
.pm-avatar--internal {
  background: var(--red);
  color: var(--on-red);
}
.pm-avatar--external {
  border: var(--hairline) solid var(--border2);
  background: var(--card2);
  color: var(--text2);
}
.pm-avatar--sm {
  width: var(--avatar-sm);
  height: var(--avatar-sm);
  font-size: var(--fs-label);
}
.pm-avatar--lg {
  width: var(--avatar-lg);
  height: var(--avatar-lg);
  font-size: var(--fs-sm);
}
</style>
