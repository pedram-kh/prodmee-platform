<script setup lang="ts">
import { computed, provide, useId } from 'vue'

import { CircleAlert } from '@lucide/vue'

import PmIcon from './PmIcon.vue'
import { fieldKey } from './field'

/*
 * Form field (prototype .f, line 645): mono uppercase label, the control (slot), hint and error.
 * The control picks up id, aria-describedby, aria-invalid and required from this field.
 * `suggested` (P2-03 re-walk fix X1): the tag's text when the value was proposed by Sícala; the
 * control gets the violet border and glow, and the tag is part of its description.
 */
const props = withDefaults(
  defineProps<{
    label: string
    hint?: string
    error?: string
    required?: boolean
    suggested?: string
  }>(),
  {
    hint: undefined,
    error: undefined,
    required: false,
    suggested: undefined,
  },
)

const id = `pm-field-${useId()}`
const hintId = `${id}-hint`
const errorId = `${id}-error`
const suggestedId = `${id}-suggested`
const describedBy = computed(
  () =>
    [props.suggested ? suggestedId : null, props.hint ? hintId : null, props.error ? errorId : null]
      .filter(Boolean)
      .join(' ') || undefined,
)

provide(fieldKey, {
  id,
  describedBy,
  invalid: computed(() => Boolean(props.error)),
  required: computed(() => props.required),
})
</script>

<template>
  <div
    class="pm-field"
    :class="{ 'pm-field--invalid': error, 'pm-field--suggested': suggested }"
    :data-suggested="suggested ? '' : undefined"
  >
    <label class="pm-field__label" :for="id">{{ label }}</label>
    <slot />
    <p v-if="suggested" :id="suggestedId" class="pm-field__suggested" data-test="field-suggested">
      {{ suggested }}
    </p>
    <p v-if="hint" :id="hintId" class="pm-field__hint">{{ hint }}</p>
    <p v-if="error" :id="errorId" class="pm-field__error">
      <PmIcon :icon="CircleAlert" size="sm" />{{ error }}
    </p>
  </div>
</template>

<style scoped>
.pm-field {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
}
/* CH-001 part 4: the label above the field in Caption strong (Inter); errors under it with an icon. */
.pm-field__label {
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.pm-field__hint {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.pm-field__error {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-1);
  color: var(--danger-text);
  font-size: var(--fs-xs);
}
.pm-field__suggested {
  color: var(--suggested-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-bold);
}
.pm-field__suggested::before {
  /* Decoration only: the alternative text after the slash is empty, so it is not read out. */
  content: '✦ ' / '';
}
.pm-field--suggested :deep(.pm-control) {
  border-color: var(--suggested);
  box-shadow: 0 0 var(--sp-3) var(--suggested-glow);
}
</style>
