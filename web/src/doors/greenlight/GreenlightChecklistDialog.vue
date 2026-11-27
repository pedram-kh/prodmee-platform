<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1GreenlightChecklist } from '@/api/generated/prodmee'
import { PmBadge, PmButton, PmDialog, PmInput, PmNotice } from '@/shared/design-system'
import { useGreenlight } from './context'
import { RECEIVED, RESULTS, type ChecklistItem } from './types'

/*
 * P3: the 22-document check-list (the prototype's glChecklistOpen, L6195–L6252; GL_CL L6048–L6069):
 * each document with its acceptance note, Received (Yes / No / N/A), Result (Pass / Flagged / N/A)
 * and a note (P5 = A). Each choice is saved at once as an explicit value (never a flip); the note
 * when its field is left. Answered and flag counts at the top. No "Step n" (P7 = A).
 */
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const { answer, busy, run } = useGreenlight()

const checklist = computed(() => answer.value?.pipeline?.checklist ?? null)
const editable = computed(() => Boolean(answer.value?.can.run))
const notes = reactive<Record<number, string>>({})
const editing = ref<number | null>(null)
watch(
  () => checklist.value?.items,
  (items) => {
    for (const item of items ?? [])
      if (editing.value !== item.itemNo) notes[item.itemNo] = item.note ?? ''
  },
  { immediate: true },
)

const name = (item: ChecklistItem) => t(`greenlight.checklist.${item.key}`)

async function set(
  item: ChecklistItem,
  field: 'received' | 'result',
  value: string,
): Promise<void> {
  if (!editable.value || item[field] === value) return
  await run(() =>
    v1GreenlightChecklist(answer.value!.project.id, item.itemNo, { [field]: value } as never),
  )
}

async function saveNote(item: ChecklistItem): Promise<void> {
  editing.value = null
  const typed = (notes[item.itemNo] ?? '').trim()
  if (typed === (item.note ?? '').trim()) return
  await run(() =>
    v1GreenlightChecklist(answer.value!.project.id, item.itemNo, {
      note: typed === '' ? null : typed,
    }),
  )
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    size="lg"
    :title="t('greenlight.checklistDialog.title')"
    :description="answer?.project.title"
  >
    <div v-if="checklist" class="glc" data-test="gl-checklist-dialog">
      <div class="glc__status">
        <PmBadge
          :status="
            checklist.complete ? 'greenlightProgress.complete' : 'greenlightProgress.inProgress'
          "
        />
        <span data-test="gl-checklist-summary">{{
          t('greenlight.checklistDialog.summary', {
            answered: checklist.answered,
            total: checklist.total,
            flags: checklist.flags,
          })
        }}</span>
      </div>
      <PmNotice v-if="!editable" tone="info">{{
        t('greenlight.checklistDialog.readOnly')
      }}</PmNotice>
      <ol class="glc__items">
        <li
          v-for="item in checklist.items"
          :key="item.itemNo"
          class="glc__item"
          :data-test="`gl-check-${item.itemNo}`"
        >
          <div class="glc__doc">
            <p class="glc__name">{{ item.itemNo }}. {{ name(item) }}</p>
            <p class="glc__accept">{{ t(`greenlight.checklistNotes.${item.key}`) }}</p>
          </div>
          <div class="glc__controls">
            <div class="glc__control">
              <span class="glc__label" aria-hidden="true">{{
                t('greenlight.checklistDialog.received')
              }}</span>
              <div
                class="glc__seg"
                role="group"
                :aria-label="t('greenlight.checklistDialog.receivedOf', { name: name(item) })"
              >
                <button
                  v-for="v in RECEIVED"
                  :key="v"
                  type="button"
                  class="glc__segbtn"
                  :aria-pressed="item.received === v"
                  :disabled="!editable || busy"
                  :data-test="`gl-received-${v}`"
                  @click="set(item, 'received', v)"
                >
                  {{ t(`greenlight.received.${v}`) }}
                </button>
              </div>
            </div>
            <div class="glc__control">
              <span class="glc__label" aria-hidden="true">{{
                t('greenlight.checklistDialog.result')
              }}</span>
              <div
                class="glc__seg"
                role="group"
                :aria-label="t('greenlight.checklistDialog.resultOf', { name: name(item) })"
              >
                <button
                  v-for="v in RESULTS"
                  :key="v"
                  type="button"
                  class="glc__segbtn"
                  :aria-pressed="item.result === v"
                  :disabled="!editable || busy"
                  :data-test="`gl-result-${v}`"
                  @click="set(item, 'result', v)"
                >
                  {{ t(`greenlight.results.${v}`) }}
                </button>
              </div>
            </div>
            <PmBadge
              v-if="item.result"
              :status="`greenlightResult.${item.result as 'pass' | 'flag' | 'na'}`"
            />
          </div>
          <PmInput
            v-if="editable"
            v-model="notes[item.itemNo]"
            class="glc__note"
            maxlength="2000"
            :placeholder="t('greenlight.checklistDialog.note')"
            :aria-label="t('greenlight.checklistDialog.noteOf', { name: name(item) })"
            data-test="gl-check-note"
            @focus="editing = item.itemNo"
            @blur="saveNote(item)"
          />
          <p v-else-if="item.note" class="glc__accept">{{ item.note }}</p>
        </li>
      </ol>
    </div>
    <template #footer>
      <PmButton data-test="gl-checklist-close" @click="open = false">{{ t('ui.close') }}</PmButton>
    </template>
  </PmDialog>
</template>

<style scoped>
.glc {
  display: grid;
  gap: var(--sp-5);
  min-width: 0;
}
.glc__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  color: var(--text2);
  font-size: var(--fs-sm);
}
.glc__items {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glc__item {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: var(--sp-3);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.glc__doc {
  min-width: 0;
}
.glc__name {
  margin: 0;
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.glc__accept {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
}
.glc__controls {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--sp-3);
}
.glc__control {
  display: grid;
  gap: var(--sp-1);
}
.glc__label {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.glc__note {
  grid-column: 1 / -1;
}
.glc__seg {
  display: inline-flex;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  overflow: hidden;
}
.glc__segbtn {
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-3);
  border: 0;
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-sm);
  cursor: pointer;
}
.glc__segbtn + .glc__segbtn {
  border-left: var(--hairline) solid var(--border2);
}
.glc__segbtn[aria-pressed='true'] {
  background: var(--red-glow2);
  color: var(--red-text);
  font-weight: var(--fw-semibold);
}
.glc__segbtn:disabled {
  cursor: not-allowed;
}
.glc__segbtn:focus-visible {
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
@media (max-width: 760px) {
  .glc__item {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
