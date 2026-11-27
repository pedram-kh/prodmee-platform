<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { Send } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1GreenlightChecklist } from '@/api/generated/prodmee'
import { PmBadge, PmButton, PmDialog, PmNotice, PmTextarea } from '@/shared/design-system'
import { useGreenlight } from './context'
import { RECEIVED, RESULTS, type ChecklistItem } from './types'

/*
 * P3: the 22-document check-list (the prototype's glChecklistOpen, L6195–L6252; GL_CL L6048–L6069):
 * each document with its acceptance note, Received (Yes / No / N/A), Result (Pass / Flagged / N/A)
 * and a note (P5 = A). Each choice is saved at once as an explicit value (never a flip); the note
 * when its field is left. Answered and flag counts at the top. No "Step n" (P7 = A). Walk F5: the
 * note is a multi-line field that grows with its text; its line breaks are kept, and shown read-only
 * too. Walk F6: at Ready, the team sends from the footer as well; "Send" stays disabled, with how
 * many items are left beside it, until all 22 are answered (the server's `checklist.complete`).
 */
const open = defineModel<boolean>('open', { required: true })
/** Sends the project to the committee (the pipeline's own action); true when it went. */
const props = defineProps<{ send?: () => Promise<boolean> }>()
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

// The note grows with its text (where the browser has no `field-sizing: content`).
function grow(el: HTMLTextAreaElement): void {
  el.style.height = 'auto'
  el.style.height = `${el.scrollHeight}px`
}
function growAll(): void {
  void nextTick(() => {
    for (const el of document.querySelectorAll<HTMLTextAreaElement>('[data-test="gl-check-note"]'))
      grow(el)
  })
}
watch(open, (now) => now && growAll(), { immediate: true })

const sendable = computed(() => {
  const p = answer.value?.pipeline
  return Boolean(props.send && editable.value && p?.stage === 'ready' && p.status === 'open')
})
const itemsLeft = computed(() =>
  Math.max(0, (checklist.value?.total ?? 0) - (checklist.value?.answered ?? 0)),
)
async function sendNow(): Promise<void> {
  if (props.send && (await props.send())) open.value = false
}

/*
 * The writes go one after another. A choice is never disabled while a write is on its way: leaving
 * a note (its blur saves it) and clicking Yes in one go must save both (walk F5, found by e2e).
 */
let queue: Promise<unknown> = Promise.resolve()
function inTurn(write: () => Promise<unknown>): Promise<void> {
  const next = queue.then(write, write)
  queue = next.catch(() => undefined)
  return next.then(() => undefined)
}
const current = (itemNo: number) => checklist.value?.items.find((i) => i.itemNo === itemNo)

function set(item: ChecklistItem, field: 'received' | 'result', value: string): Promise<void> {
  return inTurn(async () => {
    if (!editable.value || current(item.itemNo)?.[field] === value) return
    await run(() =>
      v1GreenlightChecklist(answer.value!.project.id, item.itemNo, { [field]: value } as never),
    )
  })
}

function saveNote(item: ChecklistItem): Promise<void> {
  editing.value = null
  const typed = (notes[item.itemNo] ?? '').trim()
  return inTurn(async () => {
    if (typed === (current(item.itemNo)?.note ?? '').trim()) return
    await run(() =>
      v1GreenlightChecklist(answer.value!.project.id, item.itemNo, {
        note: typed === '' ? null : typed,
      }),
    )
  })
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
                  :disabled="!editable"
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
                  :disabled="!editable"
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
          <PmTextarea
            v-if="editable"
            v-model="notes[item.itemNo]"
            class="glc__note"
            :rows="1"
            maxlength="2000"
            :placeholder="t('greenlight.checklistDialog.note')"
            :aria-label="t('greenlight.checklistDialog.noteOf', { name: name(item) })"
            data-test="gl-check-note"
            @input="grow($event.target as HTMLTextAreaElement)"
            @focus="editing = item.itemNo"
            @blur="saveNote(item)"
          />
          <p v-else-if="item.note" class="glc__accept glc__said" data-test="gl-check-note-text">
            {{ item.note }}
          </p>
        </li>
      </ol>
    </div>
    <template #footer>
      <span
        v-if="sendable && checklist && !checklist.complete"
        id="gl-checklist-send-left"
        class="glc__left"
        data-test="gl-checklist-send-left"
        >{{ t('greenlight.ready.left', { n: itemsLeft }, itemsLeft) }}</span
      >
      <PmButton data-test="gl-checklist-close" @click="open = false">{{ t('ui.close') }}</PmButton>
      <PmButton
        v-if="sendable"
        variant="success"
        :icon="Send"
        :loading="busy"
        :disabled="!checklist?.complete"
        :aria-describedby="checklist?.complete ? undefined : 'gl-checklist-send-left'"
        data-test="gl-checklist-send"
        @click="sendNow"
        >{{ t('greenlight.ready.send') }}</PmButton
      >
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
.glc__item .glc__note {
  grid-column: 1 / -1;
  min-height: var(--control-h);
  overflow: hidden;
  resize: none;
  field-sizing: content;
}
/* A note's line breaks are kept when it is shown read-only. */
.glc__said {
  grid-column: 1 / -1;
  white-space: pre-wrap;
}
.glc__left {
  margin-right: auto;
  color: var(--text3);
  font-size: var(--fs-sm);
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
