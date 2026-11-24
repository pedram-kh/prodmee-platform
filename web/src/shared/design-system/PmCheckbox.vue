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
/* CH-001 part 4: 18 square, radius 4; checked: the accent fill with a white check. */
.pm-checkbox__input {
  flex: none;
  width: var(--checkbox);
  height: var(--checkbox);
  margin: 0;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-sm);
  background: var(--bg) no-repeat center / var(--icon-sm);
  appearance: none;
  cursor: pointer;
}
.pm-checkbox__input:checked {
  border-color: var(--red);
  background-color: var(--red);
  background-image: var(--check-mark);
}
.pm-checkbox__input:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
.pm-checkbox__input:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.pm-checkbox__label {
  font-size: var(--fs-md);
}
</style>
