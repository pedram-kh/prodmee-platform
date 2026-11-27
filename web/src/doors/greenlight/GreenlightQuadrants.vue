<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Paperclip, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1GreenlightDocumentsUrl,
  v1GreenlightQuadrantsDocumentsDestroy,
  v1GreenlightQuadrantsDocumentsStore,
  v1GreenlightQuadrantsUpdate,
} from '@/api/generated/prodmee'
import { acceptFor, useDocumentUpload } from '@/doors/slate/useDocumentUpload'
import {
  PmBadge,
  PmButton,
  PmField,
  PmIcon,
  PmTextarea,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { useGreenlight } from './context'
import { tallyLine } from './scores'
import {
  GREENLIGHT_FILE_TYPES,
  QUADRANTS,
  SCORES,
  type Quadrant,
  type QuadrantDocument,
  type QuadrantView,
  type Score,
} from './types'

/*
 * P3: the four quadrants (the prototype's L6624–L6642, GL_QUADS L6389): each its question, then
 * (Pedram's ruling D1–D5) everyone's score by name, a pill and their note (someone no longer counted
 * struck through), a count line ("2 Strong, 1 OK", among those who still count), and for whoever may
 * score (`can.score`: the team and the committee) their own Strong / OK / Weak and their own note
 * (saved when the field is left); then the quadrant's files. A file is uploaded into the project's
 * internal `greenlight` documents (the documents tab's upload flow), then linked to the quadrant
 * (P6 = A); attaching and removing stay with the team (`can.run`). Opening a file asks the pipeline
 * for a 60-second link (C1).
 */
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const { answer, busy, run } = useGreenlight()

const projectId = computed(() => answer.value!.project.id)
const can = computed(() => answer.value!.can)
const quadrants = computed<QuadrantView[]>(() =>
  QUADRANTS.map(
    (q) =>
      answer.value!.pipeline!.quadrants.find((x) => x.quadrant === q) ?? {
        quadrant: q,
        scores: [],
        tally: { strong: 0, ok: 0, weak: 0 },
        mine: { score: null, note: null },
        documents: [],
      },
  ),
)

// The person's own notes being typed, from the pipeline; a new answer replaces only notes nobody
// is editing.
const notes = reactive<Record<string, string>>({})
const editing = ref<string | null>(null)
watch(
  quadrants,
  (list) => {
    for (const q of list) if (editing.value !== q.quadrant) notes[q.quadrant] = q.mine.note ?? ''
  },
  { immediate: true },
)

// Only what someone wrote is listed: a score, a note or both.
const given = (q: QuadrantView) => q.scores.filter((s) => s.score !== null || s.note)

/*
 * The person's writes go one after another; a score button is never disabled while one is on its
 * way, so leaving the note (its blur saves it) and clicking a score in one go saves both.
 */
let queue: Promise<unknown> = Promise.resolve()
function inTurn(write: () => Promise<unknown>): Promise<void> {
  const next = queue.then(write, write)
  queue = next.catch(() => undefined)
  return next.then(() => undefined)
}

function score(q: Quadrant, value: Score): Promise<void> {
  return inTurn(() => run(() => v1GreenlightQuadrantsUpdate(projectId.value, q, { score: value })))
}

function saveNote(q: Quadrant): Promise<void> {
  editing.value = null
  const typed = notes[q] ?? ''
  return inTurn(async () => {
    const stored = quadrants.value.find((x) => x.quadrant === q)?.mine.note ?? ''
    if (typed.trim() === stored.trim()) return
    await run(() =>
      v1GreenlightQuadrantsUpdate(projectId.value, q, {
        note: typed.trim() === '' ? null : typed,
      }),
    )
  })
}

const upload = useDocumentUpload(() => projectId.value)
const uploadingTo = ref<Quadrant | null>(null)
const uploadingName = ref('')
const accept = acceptFor(GREENLIGHT_FILE_TYPES)

async function attach(q: Quadrant, event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  uploadingTo.value = q
  uploadingName.value = file.name
  try {
    const done = await upload.upload(file, 'greenlight', GREENLIGHT_FILE_TYPES)
    const id = upload.uploadId.value
    if (!done || !id) {
      toast.show(t('greenlight.quadrant.uploadFailed'), 'error')
      return
    }
    if (await run(() => v1GreenlightQuadrantsDocumentsStore(projectId.value, q, { uploadId: id })))
      toast.show(t('greenlight.quadrant.attached', { name: file.name }), 'ok')
  } finally {
    uploadingTo.value = null
    upload.reset()
  }
}

async function open(doc: QuadrantDocument): Promise<void> {
  const response = await v1GreenlightDocumentsUrl(projectId.value, doc.id)
  if (response.status !== 200) {
    toast.show(t('greenlight.quadrant.openFailed'), 'error')
    return
  }
  window.open(response.data.data.url, '_blank', 'noopener')
}

async function remove(q: Quadrant, doc: QuadrantDocument): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.quadrant.removeTitle'),
    message: t('greenlight.quadrant.removeText', {
      name: doc.name,
      quadrant: t(`greenlight.quadrants.${q}`),
    }),
    confirmLabel: t('greenlight.quadrant.removeFile', { name: doc.name }),
    danger: true,
  })
  if (!ok) return
  await run(() => v1GreenlightQuadrantsDocumentsDestroy(projectId.value, q, doc.id))
}
</script>

<template>
  <ul class="glq">
    <li
      v-for="q in quadrants"
      :key="q.quadrant"
      class="glq__card"
      :data-test="`gl-quadrant-${q.quadrant}`"
    >
      <div class="glq__head">
        <div class="glq__title">
          <h3 class="glq__name">{{ t(`greenlight.quadrants.${q.quadrant}`) }}</h3>
          <p class="glq__question">{{ t(`greenlight.quadrantQuestions.${q.quadrant}`) }}</p>
        </div>
      </div>

      <!-- Everyone's score by name (D3), and the count among those who still count. -->
      <ul
        v-if="given(q).length"
        class="glq__scores"
        :aria-label="
          t('greenlight.quadrant.scoresOf', { quadrant: t(`greenlight.quadrants.${q.quadrant}`) })
        "
        data-test="gl-quadrant-scores"
      >
        <li
          v-for="(row, i) in given(q)"
          :key="row.person.id ?? `x${i}`"
          class="glq__score"
          :class="{ 'glq__score--gone': !row.person.counts }"
          data-test="gl-quadrant-score"
        >
          <span class="glq__who">
            <span class="glq__person">{{ row.person.name }}</span>
            <span v-if="!row.person.counts" class="glq__muted">{{
              ` · ${t('greenlight.vote.notCounted')}`
            }}</span>
          </span>
          <PmBadge
            v-if="row.score"
            :status="`greenlightScore.${row.score}`"
            data-test="gl-quadrant-score-pill"
          />
          <span v-else class="glq__muted">{{ t('greenlight.quadrant.noScore') }}</span>
          <p v-if="row.note" class="glq__said" data-test="gl-quadrant-score-note">
            {{ row.note }}
          </p>
        </li>
      </ul>
      <p v-else class="glq__note" data-test="gl-quadrant-none">
        {{ t('greenlight.quadrant.noScores') }}
      </p>
      <p v-if="tallyLine(t, q.tally)" class="glq__tally" data-test="gl-quadrant-tally">
        {{ tallyLine(t, q.tally) }}
      </p>

      <!-- The person's own score and note (D2: each writes only their own). -->
      <div v-if="can.score" class="glq__mine" data-test="gl-quadrant-mine">
        <div class="glq__control">
          <span class="glq__label" aria-hidden="true">{{
            t('greenlight.quadrant.yourScore')
          }}</span>
          <div
            class="glq__seg"
            role="group"
            :aria-label="
              t('greenlight.quadrant.scoreOf', {
                quadrant: t(`greenlight.quadrants.${q.quadrant}`),
              })
            "
          >
            <button
              v-for="s in SCORES"
              :key="s"
              type="button"
              class="glq__segbtn"
              :aria-pressed="q.mine.score === s"
              :data-test="`gl-score-${s}`"
              @click="score(q.quadrant, s)"
            >
              {{ t(`greenlight.scores.${s}`) }}
            </button>
          </div>
        </div>
        <PmField :label="t('greenlight.quadrant.yourNote')">
          <PmTextarea
            v-model="notes[q.quadrant]"
            :rows="2"
            maxlength="5000"
            data-test="gl-quadrant-note"
            @focus="editing = q.quadrant"
            @blur="saveNote(q.quadrant)"
          />
        </PmField>
      </div>

      <ul v-if="q.documents.length" class="glq__files">
        <li v-for="doc in q.documents" :key="doc.id" class="glq__file" data-test="gl-quadrant-file">
          <PmIcon :icon="Paperclip" size="sm" />
          <button
            v-if="doc.ready"
            type="button"
            class="glq__open"
            :aria-label="t('greenlight.quadrant.openFile', { name: doc.name })"
            data-test="gl-quadrant-file-open"
            @click="open(doc)"
          >
            {{ doc.name }}
          </button>
          <span v-else class="glq__pending"
            >{{ doc.name }} · {{ t('greenlight.quadrant.checking') }}</span
          >
          <PmButton
            v-if="can.run"
            size="sm"
            variant="ghost"
            :icon="X"
            icon-only
            :label="t('greenlight.quadrant.removeFile', { name: doc.name })"
            :disabled="busy"
            data-test="gl-quadrant-file-remove"
            @click="remove(q.quadrant, doc)"
          />
        </li>
      </ul>
      <p v-else-if="!can.run" class="glq__note">{{ t('greenlight.quadrant.noFiles') }}</p>

      <div v-if="can.run" class="glq__attach">
        <p v-if="uploadingTo === q.quadrant" class="glq__note" role="status">
          {{ t('greenlight.quadrant.uploading', { name: uploadingName }) }}
          {{ upload.phase.value === 'uploading' ? `${upload.progress.value}%` : '' }}
        </p>
        <label v-else class="glq__attachbtn">
          <PmIcon :icon="Paperclip" size="sm" />
          <span>{{ t('greenlight.quadrant.attach') }}</span>
          <input
            type="file"
            class="glq__input"
            :accept="accept"
            :disabled="uploadingTo !== null"
            :aria-label="
              t('greenlight.quadrant.attachTo', {
                quadrant: t(`greenlight.quadrants.${q.quadrant}`),
              })
            "
            data-test="gl-quadrant-attach"
            @change="attach(q.quadrant, $event)"
          />
        </label>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.glq {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(var(--depth-field-min), 100%), 1fr));
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glq__card {
  display: grid;
  align-content: start;
  gap: var(--sp-3);
  min-width: 0;
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.glq__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--sp-3);
}
.glq__title {
  min-width: 0;
}
.glq__name {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.glq__question,
.glq__note,
.glq__pending {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
}
.glq__scores {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glq__score {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-1) var(--sp-2);
  min-width: 0;
}
.glq__who {
  min-width: 0;
  overflow-wrap: anywhere;
}
.glq__person {
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
}
.glq__score--gone .glq__person {
  text-decoration: line-through;
}
.glq__muted {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.glq__said {
  flex-basis: 100%;
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
.glq__tally {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.glq__mine {
  display: grid;
  gap: var(--sp-3);
  padding-top: var(--sp-3);
  border-top: var(--hairline) solid var(--border);
}
.glq__control {
  display: grid;
  justify-items: start;
  gap: var(--sp-1);
}
.glq__label {
  color: var(--text3);
  font-size: var(--fs-xs);
}
/* A segmented control: three buttons in one bordered row, the chosen one filled. */
.glq__seg {
  display: inline-flex;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  overflow: hidden;
}
.glq__segbtn {
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-4);
  border: 0;
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
  cursor: pointer;
}
.glq__segbtn + .glq__segbtn {
  border-left: var(--hairline) solid var(--border2);
}
.glq__segbtn[aria-pressed='true'] {
  background: var(--red-glow2);
  color: var(--red-text);
  font-weight: var(--fw-semibold);
}
.glq__segbtn:disabled {
  cursor: not-allowed;
}
.glq__segbtn:focus-visible {
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
.glq__files {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glq__file {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
  color: var(--text2);
}
.glq__open {
  min-width: 0;
  padding: 0;
  overflow: hidden;
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: var(--fs-sm);
  text-align: left;
  text-decoration: underline;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}
.glq__attachbtn {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-4);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r);
  color: var(--text2);
  font-size: var(--fs-sm);
  cursor: pointer;
}
.glq__attachbtn:focus-within {
  outline: var(--bw-top-accent) solid var(--red-text);
}
/* The file input covers its label (clickable, focusable) but is not drawn. */
.glq__input {
  position: absolute;
  inset: 0;
  width: 100%;
  opacity: 0;
  cursor: pointer;
}
</style>
