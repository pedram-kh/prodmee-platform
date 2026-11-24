<script setup lang="ts">
import { computed, ref } from 'vue'
import { X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'
import { useField } from './field'

/*
 * A list of short texts as removable chips (P1-04: specialties; prototype 5713, 5653-5657). Type
 * and press Enter (or Add); duplicates (ignoring case), empty entries and entries over `maxLength`
 * are refused, and nothing is added beyond `max`. Inside a PmField the input takes the field's id.
 */
const props = withDefaults(
  defineProps<{ max: number; maxLength: number; placeholder?: string }>(),
  {
    placeholder: undefined,
  },
)
const items = defineModel<string[]>({ required: true })
const { t } = useI18n()
const field = useField()
const draft = ref('')
const full = computed(() => items.value.length >= props.max)

function add(): void {
  const value = draft.value.trim()
  if (value === '' || value.length > props.maxLength || full.value) return
  if (items.value.some((item) => item.toLowerCase() === value.toLowerCase())) return
  items.value = [...items.value, value]
  draft.value = ''
}

function remove(index: number): void {
  items.value = items.value.filter((_, i) => i !== index)
}
</script>

<template>
  <div class="pm-chips">
    <ul v-if="items.length > 0" class="pm-chips__list">
      <li v-for="(item, index) in items" :key="item" class="pm-chips__chip" data-test="chip">
        <span>{{ item }}</span>
        <button
          type="button"
          class="pm-chips__remove"
          :aria-label="t('chips.remove', { item })"
          @click="remove(index)"
        >
          <PmIcon :icon="X" size="sm" />
        </button>
      </li>
    </ul>
    <div class="pm-chips__entry">
      <input
        :id="field?.id"
        v-model="draft"
        class="pm-chips__input"
        type="text"
        :maxlength="maxLength"
        :placeholder="placeholder"
        :disabled="full"
        :aria-describedby="field?.describedBy.value"
        :aria-invalid="field?.invalid.value || undefined"
        data-test="chips-input"
        @keydown.enter.prevent="add"
      />
      <button
        type="button"
        class="pm-chips__add"
        :disabled="full || draft.trim() === ''"
        data-test="chips-add"
        @click="add"
      >
        {{ t('chips.add') }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.pm-chips {
  display: grid;
  gap: var(--sp-3);
}
.pm-chips__list {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.pm-chips__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  padding: var(--sp-1) var(--sp-2) var(--sp-1) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card2);
  font-size: var(--fs-sm);
}
.pm-chips__remove {
  display: grid;
  place-items: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-round);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.pm-chips__remove:hover {
  color: var(--text);
}
.pm-chips__entry {
  display: flex;
  gap: var(--sp-3);
}
.pm-chips__input {
  flex: 1;
  min-width: 0;
  height: var(--control-h);
  padding: 0 var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r);
  background: var(--bg);
  color: var(--text);
  font: inherit;
  font-size: var(--fs-input);
}
.pm-chips__input:hover {
  border-color: var(--border2);
}
.pm-chips__input:focus {
  border-color: var(--red-text);
  outline: none;
}
.pm-chips__input:focus-visible {
  box-shadow: var(--focus-ring);
}
.pm-chips__input[aria-invalid='true'] {
  border-color: var(--danger);
}
.pm-chips__add {
  min-height: var(--control-h);
  padding: 0 var(--sp-5);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
  cursor: pointer;
}
.pm-chips__add:disabled {
  color: var(--text3);
  cursor: not-allowed;
}
@media (max-width: 760px) {
  .pm-chips__input {
    font-size: var(--fs-input-phone);
  }
}
</style>
