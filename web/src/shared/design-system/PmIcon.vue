<script setup lang="ts">
import type { Component } from 'vue'

// Lucide icon with a token size (P3 = A). Decorative unless a label is given.
withDefaults(defineProps<{ icon: Component; size?: 'sm' | 'md' | 'lg'; label?: string }>(), {
  size: 'md',
  label: undefined,
})
</script>

<template>
  <component
    :is="icon"
    :class="['pm-icon', `pm-icon--${size}`]"
    :aria-hidden="label ? undefined : 'true'"
    :aria-label="label"
    :role="label ? 'img' : undefined"
    focusable="false"
  />
</template>

<style scoped>
.pm-icon {
  flex: none;
  width: var(--icon-md);
  height: var(--icon-md);
  stroke-width: 2;
}
.pm-icon--sm {
  width: var(--icon-sm);
  height: var(--icon-sm);
}
.pm-icon--lg {
  width: var(--icon-lg);
  height: var(--icon-lg);
}
</style>
