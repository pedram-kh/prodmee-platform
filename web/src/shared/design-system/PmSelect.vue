<script setup lang="ts">
import { useField } from './field'

/** Native select (best on phones and with screen readers), styled. */
export interface SelectOption {
  value: string
  label: string
  disabled?: boolean
}

const model = defineModel<string>({ default: '' })
defineProps<{ options: SelectOption[]; size?: 'md' | 'sm' }>()
const field = useField()
</script>

<template>
  <select
    :id="field?.id"
    v-model="model"
    class="pm-control pm-select"
    :class="{ 'pm-select--sm': size === 'sm' }"
    :aria-describedby="field?.describedBy.value"
    :aria-invalid="field?.invalid.value ? 'true' : undefined"
    :required="field?.required.value || undefined"
  >
    <option v-for="o in options" :key="o.value" :value="o.value" :disabled="o.disabled">
      {{ o.label }}
    </option>
  </select>
</template>

<style scoped src="./control.css"></style>
<style scoped>
.pm-select {
  cursor: pointer;
}
.pm-select option {
  background: var(--surface);
}
.pm-select--sm {
  min-height: var(--control-h-sm);
  padding: var(--sp-1) var(--sp-3);
  font-size: var(--fs-sm);
}
</style>
