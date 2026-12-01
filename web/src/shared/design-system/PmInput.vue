<script setup lang="ts">
import { useField } from './field'

// Text input; inside a PmField it takes the field's id and aria wiring.
const model = defineModel<string>({ default: '' })
withDefaults(
  defineProps<{
    type?: 'text' | 'email' | 'search' | 'number' | 'tel' | 'url' | 'date' | 'time'
  }>(),
  {
    type: 'text',
  },
)
const field = useField()
</script>

<template>
  <input
    :id="field?.id"
    v-model="model"
    class="pm-control"
    :type="type"
    :aria-describedby="field?.describedBy.value"
    :aria-invalid="field?.invalid.value ? 'true' : undefined"
    :required="field?.required.value || undefined"
  />
</template>

<style scoped src="./control.css"></style>
