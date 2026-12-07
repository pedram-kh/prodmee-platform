<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmButton, PmCard, PmField, PmNotice, PmTextarea } from '@/shared/design-system'
import TermsEditor from './TermsEditor.vue'
import { NOTE_MAX, filledTerms, incompleteTerms, type Term } from './deals'

/*
 * P4 run 2: an answer with new terms, the producer's revised offer (prototype ctOfferRoom's reply,
 * N5018–5021) and the writer's counter (wOfferRoom's, N5252–5255). The rows start from the other
 * side's latest terms ("Use these terms" puts them back); a term or a message is needed.
 */
const props = defineProps<{
  title: string
  placeholder: string
  sendLabel: string
  suggested: Term[]
  busy: boolean
  refusal: string | null
  /** P4 run 3: Sícala's suggestion (a term and a message), filled in for the writer to review. */
  prefill?: { note?: string; term?: Term } | null
}>()
const emit = defineEmits<{ send: [answer: { terms: Term[]; note: string | null }]; cancel: [] }>()
const { t } = useI18n()

const copy = (terms: Term[]) =>
  terms.length > 0 ? terms.map((x) => ({ ...x })) : [{ label: '', value: '' }]
function withPrefill(terms: Term[]): Term[] {
  const term = props.prefill?.term
  if (!term) return terms
  const same = terms.find((x) => x.label.trim().toLowerCase() === term.label.trim().toLowerCase())
  if (same) {
    same.value = term.value
    return terms
  }
  const filled = terms.filter((x) => x.label.trim() !== '' || x.value.trim() !== '')
  return [...filled, { ...term }]
}
const rows = ref<Term[]>(withPrefill(copy(props.suggested)))
const note = ref(props.prefill?.note ?? '')
const tried = ref(false)

const error = computed(() => {
  if (!tried.value) return undefined
  if (incompleteTerms(rows.value)) return t('content.deals.terms.incomplete')
  if (filledTerms(rows.value).length === 0 && note.value.trim() === '')
    return t('content.deals.terms.needTermsOrNote')
  return undefined
})

function useSuggested(): void {
  rows.value = copy(props.suggested)
}
function send(): void {
  tried.value = true
  if (error.value) return
  emit('send', { terms: filledTerms(rows.value), note: note.value.trim() || null })
}
</script>

<template>
  <PmCard>
    <form class="answer" data-test="answer-form" novalidate @submit.prevent="send">
      <div class="answer__head">
        <h2 class="answer__title">{{ title }}</h2>
        <PmButton size="sm" variant="ghost" data-test="answer-use-terms" @click="useSuggested">{{
          t('content.deals.room.useTerms')
        }}</PmButton>
      </div>
      <TermsEditor
        v-model="rows"
        :invalid="Boolean(error)"
        :described-by="error ? 'answer-error' : undefined"
      />
      <PmField :label="t('content.deals.room.message')">
        <PmTextarea
          v-model="note"
          :rows="3"
          :maxlength="NOTE_MAX"
          :placeholder="placeholder"
          data-test="answer-note"
        />
      </PmField>
      <p v-if="error" id="answer-error" class="answer__error" role="alert" data-test="answer-error">
        {{ error }}
      </p>
      <PmNotice v-if="refusal" tone="error" data-test="answer-refusal">{{ refusal }}</PmNotice>
      <div class="answer__actions">
        <PmButton data-test="answer-cancel" @click="emit('cancel')">{{
          t('content.deals.room.cancel')
        }}</PmButton>
        <PmButton type="submit" variant="primary" :loading="busy" data-test="answer-send">{{
          sendLabel
        }}</PmButton>
      </div>
    </form>
  </PmCard>
</template>

<style scoped>
.answer {
  display: grid;
  gap: var(--sp-4);
}
.answer__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.answer__title {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.answer__error {
  margin: 0;
  color: var(--danger-text);
  font-size: var(--fs-sm);
}
.answer__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--sp-3);
}
</style>
