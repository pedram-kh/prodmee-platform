<script setup lang="ts">
import { Plus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { PmButton, PmInput } from '@/shared/design-system'
import { MAX_TERMS, TERM_LABEL_MAX, TERM_VALUE_MAX, type Term } from './deals'

/*
 * P4 run 2: an offer's terms as rows of a name and a value (prototype moTerms, N4952–4964): the
 * column names once, "+ Add term" (ten at most) and a row's remove. Used by Make an offer, the
 * producer's revised offer and the writer's counter.
 */
const rows = defineModel<Term[]>({ required: true })
defineProps<{ invalid?: boolean; describedBy?: string }>()
const { t } = useI18n()

function add(): void {
  if (rows.value.length < MAX_TERMS) rows.value = [...rows.value, { label: '', value: '' }]
}
function remove(index: number): void {
  rows.value = rows.value.filter((_, i) => i !== index)
}
</script>

<template>
  <div class="terms" data-test="terms">
    <div class="terms__head" aria-hidden="true">
      <span>{{ t('content.deals.terms.label') }}</span>
      <span>{{ t('content.deals.terms.value') }}</span>
    </div>
    <ul class="terms__list">
      <li v-for="(row, i) in rows" :key="i" class="terms__row" data-test="term-row">
        <PmInput
          v-model="row.label"
          :maxlength="TERM_LABEL_MAX"
          :placeholder="t('content.deals.terms.labelPlaceholder')"
          :aria-label="t('content.deals.terms.labelNamed', { n: i + 1 })"
          :aria-invalid="invalid ? 'true' : undefined"
          :aria-describedby="describedBy"
          data-test="term-label"
        />
        <PmInput
          v-model="row.value"
          :maxlength="TERM_VALUE_MAX"
          :placeholder="t('content.deals.terms.valuePlaceholder')"
          :aria-label="t('content.deals.terms.valueNamed', { n: i + 1 })"
          :aria-invalid="invalid ? 'true' : undefined"
          :aria-describedby="describedBy"
          data-test="term-value"
        />
        <PmButton
          variant="ghost"
          size="sm"
          :icon="X"
          icon-only
          :label="t('content.deals.terms.remove', { n: i + 1 })"
          :disabled="rows.length <= 1"
          data-test="term-remove"
          @click="remove(i)"
        />
      </li>
    </ul>
    <div>
      <PmButton
        size="sm"
        :icon="Plus"
        :disabled="rows.length >= MAX_TERMS"
        data-test="term-add"
        @click="add"
        >{{ t('content.deals.terms.add') }}</PmButton
      >
    </div>
  </div>
</template>

<style scoped>
.terms {
  display: grid;
  gap: var(--sp-2);
}
.terms__head,
.terms__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
  gap: var(--sp-2);
  align-items: center;
}
.terms__head {
  padding-right: calc(var(--control-h-sm) + var(--sp-2));
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.terms__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
