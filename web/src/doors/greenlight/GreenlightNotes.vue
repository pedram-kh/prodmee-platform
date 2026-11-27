<script setup lang="ts">
import { computed, ref } from 'vue'
import { Pencil, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1GreenlightNotesDestroy,
  v1GreenlightNotesStore,
  v1GreenlightNotesUpdate,
} from '@/api/generated/prodmee'
import { PmButton, PmField, PmTextarea, useConfirm } from '@/shared/design-system'
import { fullDate, relativeTime } from '@/shared/time'
import { useGreenlight } from './context'
import type { NoteView } from './types'

/*
 * P3: the pipeline's notes (the prototype's L6695–L6730): everyone who views the pipeline reads
 * them, with author and time; the project's team adds one; the author edits theirs; the author or
 * an owner or admin deletes one (the API's `can` per note).
 */
const { t, locale } = useI18n()
const confirm = useConfirm()
const { answer, busy, run } = useGreenlight()

const p = computed(() => answer.value!.pipeline!)
const projectId = computed(() => answer.value!.project.id)
const draft = ref('')
const editingId = ref<string | null>(null)
const editText = ref('')

async function post(): Promise<void> {
  const body = draft.value.trim()
  if (!body) return
  if (await run(() => v1GreenlightNotesStore(projectId.value, { body }))) draft.value = ''
}

function edit(note: NoteView): void {
  editingId.value = note.id
  editText.value = note.body
}

async function save(note: NoteView): Promise<void> {
  const body = editText.value.trim()
  if (!body) return
  if (await run(() => v1GreenlightNotesUpdate(projectId.value, note.id, { body })))
    editingId.value = null
}

async function remove(note: NoteView): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.notes.deleteTitle'),
    message: t('greenlight.notes.deleteText'),
    confirmLabel: t('greenlight.notes.delete'),
    danger: true,
  })
  if (ok) await run(() => v1GreenlightNotesDestroy(projectId.value, note.id))
}
</script>

<template>
  <section class="gln" aria-labelledby="gl-notes-title" data-test="gl-notes">
    <h2 id="gl-notes-title" class="gln__title">{{ t('greenlight.notes.title') }}</h2>
    <ul v-if="p.notes.length" class="gln__list">
      <li v-for="note in p.notes" :key="note.id" class="gln__note" data-test="gl-note">
        <p class="gln__meta">
          <span class="gln__author">{{ note.author.name }}</span>
          ·
          <time :datetime="note.createdAt" :title="fullDate(note.createdAt, locale)">{{
            relativeTime(note.createdAt, locale)
          }}</time>
          <template v-if="note.editedAt"> · {{ t('greenlight.notes.edited') }}</template>
        </p>
        <template v-if="editingId === note.id">
          <PmField :label="t('greenlight.notes.edit')">
            <PmTextarea v-model="editText" :rows="3" maxlength="2000" data-test="gl-note-edit" />
          </PmField>
          <div class="gln__buttons">
            <PmButton
              size="sm"
              variant="soft"
              :disabled="busy"
              data-test="gl-note-save"
              @click="save(note)"
              >{{ t('greenlight.notes.save') }}</PmButton
            >
            <PmButton size="sm" variant="ghost" @click="editingId = null">{{
              t('greenlight.notes.cancel')
            }}</PmButton>
          </div>
        </template>
        <template v-else>
          <p class="gln__body">{{ note.body }}</p>
          <div v-if="note.can.edit || note.can.delete" class="gln__buttons">
            <PmButton
              v-if="note.can.edit"
              size="sm"
              variant="ghost"
              :icon="Pencil"
              icon-only
              :label="t('greenlight.notes.edit')"
              data-test="gl-note-edit-open"
              @click="edit(note)"
            />
            <PmButton
              v-if="note.can.delete"
              size="sm"
              variant="ghost"
              :icon="Trash2"
              icon-only
              :label="t('greenlight.notes.delete')"
              :disabled="busy"
              data-test="gl-note-delete"
              @click="remove(note)"
            />
          </div>
        </template>
      </li>
    </ul>
    <p v-else class="gln__muted">{{ t('greenlight.notes.empty') }}</p>
    <form v-if="answer!.can.run" class="gln__form" @submit.prevent="post">
      <PmField :label="t('greenlight.notes.new')">
        <PmTextarea v-model="draft" :rows="2" maxlength="2000" data-test="gl-note-new" />
      </PmField>
      <div>
        <PmButton
          type="submit"
          variant="soft"
          :disabled="busy || draft.trim() === ''"
          data-test="gl-note-post"
          >{{ t('greenlight.notes.post') }}</PmButton
        >
      </div>
    </form>
  </section>
</template>

<style scoped>
.gln {
  display: grid;
  gap: var(--sp-3);
}
.gln__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.gln__list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.gln__note {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.gln__meta,
.gln__muted {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.gln__author {
  color: var(--text2);
  font-weight: var(--fw-semibold);
}
.gln__body {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.gln__buttons {
  display: flex;
  gap: var(--sp-2);
}
.gln__form {
  display: grid;
  gap: var(--sp-3);
}
</style>
