<script setup lang="ts">
import { useId } from 'vue'

// Native checkbox with its label (prototype: accent-color red, lines 281/355).
const model = defineModel<boolean>({ default: false })
defineProps<{ label: string }>()
const id = `pm-check-${useId()}`
</script>

<template>
  <span class="pm-checkbox">
    <input :id="id" v-model="model" type="checkbox" class="pm-checkbox__input" />
    <label :for="id" class="pm-checkbox__label">{{ label }}</label>
  </span>
</template>

<style scoped>
.pm-checkbox {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-3);
}
.pm-checkbox__input {
  width: var(--icon-md);
  height: var(--icon-md);
  margin: 0;
  accent-color: var(--red);
}
.pm-checkbox__label {
  font-size: var(--fs-md);
}
</style>
