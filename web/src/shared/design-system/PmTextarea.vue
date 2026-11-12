<script setup lang="ts">
import { useField } from './field'

// Multi-line text (P6 = A).
const model = defineModel<string>({ default: '' })
withDefaults(defineProps<{ rows?: number }>(), { rows: 4 })
const field = useField()
</script>

<template>
  <textarea
    :id="field?.id"
    v-model="model"
    class="pm-control pm-textarea"
    :rows="rows"
    :aria-describedby="field?.describedBy.value"
    :aria-invalid="field?.invalid.value ? 'true' : undefined"
    :required="field?.required.value || undefined"
  />
</template>

<style scoped src="./control.css"></style>
<style scoped>
.pm-textarea {
  resize: vertical;
  line-height: var(--lh-body);
}
</style>
