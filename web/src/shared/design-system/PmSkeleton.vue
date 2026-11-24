<script setup lang="ts">
// Placeholder blocks while content loads; hidden from assistive technology.
withDefaults(defineProps<{ lines?: number }>(), { lines: 3 })
</script>

<template>
  <div class="pm-skeleton" aria-hidden="true">
    <span v-for="n in lines" :key="n" class="pm-skeleton__line" />
  </div>
</template>

<style scoped>
.pm-skeleton {
  display: grid;
  gap: var(--sp-3);
}
.pm-skeleton__line {
  display: block;
  height: var(--sp-5);
  border-radius: var(--r-md);
  background: var(--card2);
  animation: pm-pulse 1.4s ease-in-out infinite;
}
@media (prefers-reduced-motion: reduce) {
  .pm-skeleton__line {
    animation: none;
  }
}
.pm-skeleton__line:last-child {
  width: 60%;
}
@keyframes pm-pulse {
  50% {
    opacity: 0.5;
  }
}
</style>
