<script setup lang="ts">
import { computed, provide, useId } from 'vue'

import { fieldKey } from './field'

/*
 * Form field (prototype .f, line 645): mono uppercase label, the control (slot), hint and error.
 * The control picks up id, aria-describedby, aria-invalid and required from this field.
 */
const props = withDefaults(
  defineProps<{ label: string; hint?: string; error?: string; required?: boolean }>(),
  {
    hint: undefined,
    error: undefined,
    required: false,
  },
)

const id = `pm-field-${useId()}`
const hintId = `${id}-hint`
const errorId = `${id}-error`
const describedBy = computed(
  () =>
    [props.hint ? hintId : null, props.error ? errorId : null].filter(Boolean).join(' ') ||
    undefined,
)

provide(fieldKey, {
  id,
  describedBy,
  invalid: computed(() => Boolean(props.error)),
  required: computed(() => props.required),
})
</script>

<template>
  <div class="pm-field" :class="{ 'pm-field--invalid': error }">
    <label class="pm-field__label" :for="id">{{ label }}</label>
    <slot />
    <p v-if="hint" :id="hintId" class="pm-field__hint">{{ hint }}</p>
    <p v-if="error" :id="errorId" class="pm-field__error">{{ error }}</p>
  </div>
</template>

<style scoped>
.pm-field {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
}
.pm-field__label {
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.pm-field__hint {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.pm-field__error {
  color: var(--danger-text);
  font-size: var(--fs-xs);
}
</style>
