<script setup lang="ts">
// Surface (prototype .card, lines 107-109) with optional header and footer.
withDefaults(defineProps<{ as?: string; padded?: boolean }>(), { as: 'section', padded: true })
</script>

<template>
  <component :is="as" class="pm-card" :class="{ 'pm-card--padded': padded }">
    <header v-if="$slots.header" class="pm-card__header"><slot name="header" /></header>
    <slot />
    <footer v-if="$slots.footer" class="pm-card__footer"><slot name="footer" /></footer>
  </component>
</template>

<style scoped>
/* CH-001 part 4: the system's card: surface, 1px border, radius 10, padding 20, no shadow. */
.pm-card {
  display: grid;
  gap: var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.pm-card--padded {
  padding: var(--sp-6);
}
.pm-card__header,
.pm-card__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
</style>
