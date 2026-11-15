<script setup lang="ts">
/*
 * A polite live region (P2-01, D5): screen readers read `message` when it changes, without moving
 * focus. Visually hidden. The board announces pick-up, moves, drops and conflicts through it.
 */
defineProps<{ message: string }>()
</script>

<template>
  <div
    class="visually-hidden"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    data-test="live-region"
  >
    {{ message }}
  </div>
</template>
