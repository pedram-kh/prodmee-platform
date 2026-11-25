<script setup lang="ts">
import type { StatusKey } from '@/shared/design-system'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
  ArrowDown,
  ArrowUp,
  Download,
  ExternalLink,
  MessageSquare,
  Pencil,
  Pin,
  Play,
  ScanText,
  Trash2,
  Upload,
} from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsDocumentsDestroy,
  v1ProjectsDocumentsIndex,
  v1ProjectsDocumentsUpdate,
  v1ProjectsDocumentsUrl,
  type DocumentResource,
  type ProjectDetailResource,
  type V1ProjectsDocumentsIndexSection,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmIcon,
  PmInput,
  PmNotice,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { useSicalaStore } from '@/shared/sicala/sicalaStore'
import TranscribeDialog from './TranscribeDialog.vue'
import VideoPlayer from './VideoPlayer.vue'
import { acceptFor, useDocumentUpload } from './useDocumentUpload'
import { onTabRefresh } from './tabRefresh'

/*
 * A project's documents (P2-03, D2–D7; prototype Files, Pitch deck, Scripts, Series bible and Budget
 * blocks, 2281–2298, 3351–3595). The collections the person's audience may see (an external never
 * sees budget documents), each with its documents in order: Open (PDF and images), Download, and
 * "Discuss with Sícala". Those who manage documents upload (one at a time), relabel, move up and down
 * and remove (a partner only what its company added). Links are asked for on click and live 60 s.
 */
/*
 * P2-05: `section` shows another part of the project page's documents (pre-production's folders,
 * production, post, delivery) with the same upload, open and remove; `heading` names it. Each
 * collection may have its own limit (dailies 200).
 */
const props = withDefaults(
  defineProps<{
    project: ProjectDetailResource
    section?: V1ProjectsDocumentsIndexSection
    heading?: string
  }>(),
  { section: 'documents', heading: undefined },
)
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const sicala = useSicalaStore()

interface CollectionMeta {
  key: string
  types: string[]
  limit?: number
}
const documents = ref<DocumentResource[]>([])
const collections = ref<CollectionMeta[]>([])
// P2-04 (QA5 = A): the collections a client sees on a share page when documents are shared are
// "Client-visible", the others "Internal"; marked for the project's own company only.
const CLIENT_VISIBLE = ['pitch_deck', 'general']
const ownCompany = computed(() => props.project.audience === 'internal' && !props.project.sharedBy)
const perCollection = ref(20)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const uploadingTo = ref<string | null>(null)
const editing = ref<string | null>(null)
const draftLabel = ref('')
const upload = useDocumentUpload(() => props.project.id)

const manage = computed(() => props.project.can.manageDocuments)
const readable = computed(() =>
  (props.section === 'documents'
    ? ['pitch_deck', 'general', 'scripts', 'bible', 'budget']
    : []
  ).flatMap((c) =>
    documents.value.filter((d) => d.collection === c && d.aiReadable && d.status === 'ready'),
  ),
)

function inCollection(key: string): DocumentResource[] {
  return documents.value.filter((d) => d.collection === key)
}

async function load(): Promise<void> {
  const response = await v1ProjectsDocumentsIndex(
    props.project.id,
    props.section === 'documents' ? undefined : { section: props.section },
  )
  if (response.status === 200) {
    documents.value = response.data.data
    collections.value = response.data.meta.collections as unknown as CollectionMeta[]
    perCollection.value = response.data.meta.perCollection
    state.value = 'ready'
  } else state.value = 'error'
}

onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)
watch(() => props.project.id, load)

async function choose(collection: CollectionMeta, event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  uploadingTo.value = collection.key
  const done = await upload.upload(file, collection.key, collection.types)
  if (done) {
    toast.show(t('documents.uploaded', { name: file.name }), 'ok')
    uploadingTo.value = null
    upload.reset()
  }
  await load()
}

/** P2-05: resume a video upload that stopped part-way (only the missing parts are sent). */
async function resumeUpload(): Promise<void> {
  if (await upload.resume()) {
    toast.show(t('video.uploaded'), 'ok')
    uploadingTo.value = null
    upload.reset()
  }
  await load()
}

function errorText(): string {
  const e = upload.error.value
  if (!e) return ''
  if (e === 'rejected')
    return t(
      `documents.rejected.${upload.reason.value ?? 'failed'}`,
      t('documents.rejected.failed'),
    )
  return t(`documents.errors.${e}`, { max: perCollection.value })
}

async function openDocument(doc: DocumentResource, download: boolean): Promise<void> {
  const response = await v1ProjectsDocumentsUrl(
    props.project.id,
    doc.id,
    download ? { download: true } : undefined,
  )
  if (response.status !== 200) {
    toast.show(t('documents.openFailed'), 'error')
    await load()
    return
  }
  const url = (response.data as { data: { url: string } }).data.url
  if (download) {
    const a = document.createElement('a')
    a.href = url
    a.rel = 'noopener'
    a.click()
  } else {
    window.open(url, '_blank', 'noopener')
  }
}

function startEdit(doc: DocumentResource): void {
  editing.value = doc.id
  draftLabel.value = doc.label ?? doc.name ?? ''
}

async function saveLabel(doc: DocumentResource): Promise<void> {
  const response = await v1ProjectsDocumentsUpdate(props.project.id, doc.id, {
    label: draftLabel.value.trim() || null,
  })
  editing.value = null
  if (response.status !== 204) toast.show(t('errors.generic'), 'error')
  await load()
}

// P2-05 (DB-4, QB4 = B): production's dated collections are listed newest first (no move); a
// shooting plan is Current or Superseded, and can be pinned as current.
const DATED = ['dailies', 'shooting_plans']

async function pin(doc: DocumentResource, pinned: boolean): Promise<void> {
  const response = await v1ProjectsDocumentsUpdate(props.project.id, doc.id, { pinned })
  if (response.status !== 204) toast.show(t('errors.generic'), 'error')
  await load()
}

async function move(doc: DocumentResource, direction: 'up' | 'down'): Promise<void> {
  const response = await v1ProjectsDocumentsUpdate(props.project.id, doc.id, { move: direction })
  if (response.status !== 204) toast.show(t('errors.generic'), 'error')
  await load()
}

async function remove(doc: DocumentResource): Promise<void> {
  const ok = await confirm({
    title: t('documents.removeTitle'),
    message: t('documents.removeConfirm', { name: title(doc) }),
    confirmLabel: t('documents.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ProjectsDocumentsDestroy(props.project.id, doc.id)
  if (response.status === 204) toast.show(t('documents.removed', { name: title(doc) }), 'ok')
  else toast.show(t('errors.generic'), 'error')
  await load()
}

function discuss(docs: DocumentResource[]): void {
  const left = sicala.attach(
    docs.map((d) => ({ id: d.id, name: title(d), projectId: props.project.id })),
  )
  if (left > 0) toast.show(t('documents.askLeftOut', { count: left }, left), 'info')
}

function title(doc: DocumentResource): string {
  return doc.label ?? doc.name ?? t('documents.unnamed')
}

function size(bytes: number | null): string {
  if (bytes === null) return ''
  const mb = bytes / (1024 * 1024)
  return mb >= 1
    ? `${mb.toLocaleString(locale.value, { maximumFractionDigits: 1 })} MB`
    : `${Math.max(1, Math.round(bytes / 1024)).toLocaleString(locale.value)} KB`
}

function meta(doc: DocumentResource): string {
  return [
    doc.label && doc.name ? doc.name : null,
    size(doc.sizeBytes),
    doc.pages ? t('documents.pages', { count: doc.pages }, doc.pages) : null,
    doc.addedBy ? t('documents.addedBy', { name: doc.addedBy.name }) : null,
  ]
    .filter(Boolean)
    .join(' · ')
}

const opens = (doc: DocumentResource) => doc.kind === 'pdf' || doc.kind === 'image'

/*
 * P2-06 C-S4 (C7, QC9 = A): how Sícala reads a PDF, as a badge (a PDF with text needs none), and a
 * scanned PDF's transcription: the dialog shows the cost first; while one runs the list is read
 * again every few seconds for its progress.
 */
const READING_BADGES = ['scanned', 'mixed', 'protected', 'unreadable', 'too_long', 'transcribed']
const transcribing = ref<DocumentResource | null>(null)
const transcribeOpen = ref(false)
function transcribe(doc: DocumentResource): void {
  transcribing.value = doc
  transcribeOpen.value = true
}
let poll: ReturnType<typeof setInterval> | undefined
watch(documents, (list) => {
  const running = list.some((d) => d.transcription?.status === 'running')
  if (running && poll === undefined) poll = setInterval(load, 5000)
  if (!running && poll !== undefined) {
    clearInterval(poll)
    poll = undefined
  }
})
onUnmounted(() => clearInterval(poll))
// P2-05 (D-B6): a video plays in the page, one at a time.
const playing = ref<string | null>(null)
</script>

<template>
  <section
    class="docs"
    :data-test="section === 'documents' ? 'project-documents' : `project-documents-${section}`"
  >
    <header class="docs__head">
      <h2 class="docs__title">{{ heading ?? t('documents.title') }}</h2>
      <PmButton
        v-if="sicala.available && readable.length"
        size="sm"
        variant="ghost"
        :icon="MessageSquare"
        data-test="documents-ask"
        @click="discuss(readable)"
      >
        {{ t('documents.ask', { count: readable.length }) }}
      </PmButton>
    </header>
    <PmNotice v-if="state === 'error'" tone="error" data-test="documents-error">
      {{ t('documents.loadFailed') }}
    </PmNotice>

    <section
      v-for="c in collections"
      :key="c.key"
      class="docs__collection"
      :data-test="`documents-${c.key}`"
    >
      <div class="docs__collection-head">
        <h3 class="docs__collection-title">
          {{ t(`documents.collections.${c.key}`) }} · {{ inCollection(c.key).length }}
          <PmBadge
            v-if="ownCompany && CLIENT_VISIBLE.includes(c.key)"
            status="document.clientVisible"
            :data-test="`documents-client-${c.key}`"
          />
          <PmBadge
            v-else-if="ownCompany"
            status="document.internal"
            :data-test="`documents-internal-${c.key}`"
          />
        </h3>
        <label
          v-if="manage && inCollection(c.key).length < (c.limit ?? perCollection)"
          class="docs__upload"
          :class="{
            'docs__upload--busy':
              upload.phase.value === 'uploading' || upload.phase.value === 'processing',
          }"
        >
          <PmIcon :icon="Upload" />
          <span>{{ t('documents.upload') }}</span>
          <input
            type="file"
            class="visually-hidden"
            :accept="acceptFor(c.types)"
            :disabled="upload.phase.value === 'uploading' || upload.phase.value === 'processing'"
            :data-test="`documents-upload-${c.key}`"
            @change="choose(c, $event)"
          />
        </label>
      </div>
      <p
        v-if="
          uploadingTo === c.key &&
          (upload.phase.value === 'uploading' || upload.phase.value === 'processing')
        "
        class="docs__progress"
        role="status"
        :data-test="`documents-progress-${c.key}`"
      >
        {{
          upload.phase.value === 'uploading'
            ? t('documents.uploading', { percent: upload.progress.value })
            : t('documents.checking')
        }}
      </p>
      <PmNotice
        v-if="uploadingTo === c.key && upload.error.value"
        tone="error"
        :data-test="`documents-upload-error-${c.key}`"
      >
        {{ errorText() }}
        <PmButton
          v-if="upload.resumable.value"
          size="sm"
          variant="ghost"
          data-test="documents-upload-resume"
          @click="resumeUpload"
          >{{ t('video.resume') }}</PmButton
        >
      </PmNotice>

      <ul v-if="inCollection(c.key).length" class="docs__list">
        <li
          v-for="(doc, index) in inCollection(c.key)"
          :key="doc.id"
          class="docs__row"
          :data-test="`document-${doc.id}`"
        >
          <span class="docs__kind code" aria-hidden="true">{{
            t(`documents.kinds.${doc.kind}`)
          }}</span>
          <div class="docs__body">
            <form
              v-if="editing === doc.id"
              class="docs__label-form"
              @submit.prevent="saveLabel(doc)"
            >
              <PmInput
                v-model="draftLabel"
                :aria-label="t('documents.labelField')"
                maxlength="120"
                data-test="document-label-input"
              />
              <PmButton type="submit" size="sm" data-test="document-label-save">{{
                t('documents.save')
              }}</PmButton>
              <PmButton size="sm" variant="ghost" @click="editing = null">{{
                t('documents.cancel')
              }}</PmButton>
            </form>
            <span v-else class="docs__name" data-test="document-title">{{ title(doc) }}</span>
            <span class="docs__meta">
              {{ meta(doc) }}
              <PmBadge
                v-if="doc.status !== 'ready'"
                status="document.processing"
                data-test="document-processing"
              />
              <PmBadge
                v-if="doc.transcription?.status === 'running'"
                status="transcription.running"
                data-test="document-transcribing"
                >{{
                  t('documents.transcribe.progress', {
                    done: doc.transcription.done,
                    pages: doc.transcription.pages,
                  })
                }}</PmBadge
              >
              <PmBadge
                v-else-if="doc.transcription"
                :status="`transcription.${doc.transcription.status}` as StatusKey"
                data-test="document-transcription-stopped"
                >{{
                  t(`documents.transcribe.stopped.${doc.transcription.status}`, {
                    done: doc.transcription.done,
                  })
                }}</PmBadge
              >
              <PmBadge
                v-else-if="doc.reading && READING_BADGES.includes(doc.reading)"
                :status="`document.${doc.reading}` as StatusKey"
                :data-test="`document-reading-${doc.reading}`"
              />
              <template v-if="doc.collection === 'shooting_plans'">
                <PmBadge
                  v-if="doc.current"
                  :status="doc.pinned ? 'document.currentPinned' : 'document.current'"
                  data-test="document-current"
                />
                <PmBadge v-else status="document.superseded" data-test="document-superseded" />
              </template>
            </span>
          </div>
          <div v-if="doc.status === 'ready'" class="docs__actions">
            <PmButton
              v-if="doc.kind === 'video'"
              size="sm"
              variant="ghost"
              :icon="Play"
              icon-only
              :label="t('video.play', { name: title(doc) })"
              :aria-pressed="playing === doc.id ? 'true' : 'false'"
              data-test="document-play"
              @click="playing = playing === doc.id ? null : doc.id"
            />
            <PmButton
              v-if="opens(doc)"
              size="sm"
              variant="ghost"
              :icon="ExternalLink"
              icon-only
              :label="t('documents.open', { name: title(doc) })"
              data-test="document-open"
              @click="openDocument(doc, false)"
            />
            <PmButton
              size="sm"
              variant="ghost"
              :icon="Download"
              icon-only
              :label="t('documents.download', { name: title(doc) })"
              data-test="document-download"
              @click="openDocument(doc, true)"
            />
            <PmButton
              v-if="doc.can.transcribe && doc.transcription?.status !== 'running'"
              size="sm"
              variant="ghost"
              :icon="ScanText"
              icon-only
              :label="t('documents.transcribe.button', { name: title(doc) })"
              data-test="document-transcribe"
              @click="transcribe(doc)"
            />
            <PmButton
              v-if="sicala.available && doc.aiReadable"
              size="sm"
              variant="ghost"
              :icon="MessageSquare"
              icon-only
              :label="t('documents.discuss', { name: title(doc) })"
              data-test="document-discuss"
              @click="discuss([doc])"
            />
            <template v-if="doc.can.manage">
              <PmButton
                size="sm"
                variant="ghost"
                :icon="Pencil"
                icon-only
                :label="t('documents.rename', { name: title(doc) })"
                data-test="document-rename"
                @click="startEdit(doc)"
              />
              <PmButton
                v-if="doc.collection === 'shooting_plans'"
                size="sm"
                variant="ghost"
                :icon="Pin"
                icon-only
                :label="
                  doc.pinned
                    ? t('documents.unpin', { name: title(doc) })
                    : t('documents.pin', { name: title(doc) })
                "
                :aria-pressed="doc.pinned ? 'true' : 'false'"
                data-test="document-pin"
                @click="pin(doc, !doc.pinned)"
              />
              <PmButton
                v-if="!DATED.includes(doc.collection)"
                size="sm"
                variant="ghost"
                :icon="ArrowUp"
                icon-only
                :disabled="index === 0"
                :label="t('documents.moveUp', { name: title(doc) })"
                data-test="document-up"
                @click="move(doc, 'up')"
              />
              <PmButton
                v-if="!DATED.includes(doc.collection)"
                size="sm"
                variant="ghost"
                :icon="ArrowDown"
                icon-only
                :disabled="index === inCollection(c.key).length - 1"
                :label="t('documents.moveDown', { name: title(doc) })"
                data-test="document-down"
                @click="move(doc, 'down')"
              />
            </template>
            <PmButton
              v-if="doc.can.remove"
              size="sm"
              variant="ghost"
              :icon="Trash2"
              icon-only
              :label="t('documents.removeLabel', { name: title(doc) })"
              data-test="document-remove"
              @click="remove(doc)"
            />
          </div>
          <VideoPlayer
            v-if="playing === doc.id"
            class="docs__player"
            :project-id="project.id"
            :document-id="doc.id"
            :title="title(doc)"
            @download="openDocument(doc, true)"
          />
        </li>
      </ul>
      <p v-else-if="state === 'ready'" class="docs__none">{{ t(`documents.empty.${c.key}`) }}</p>
    </section>
    <TranscribeDialog
      v-if="transcribing"
      v-model:open="transcribeOpen"
      :project-id="project.id"
      :document-id="transcribing.id"
      :name="title(transcribing)"
      @started="load"
    />
  </section>
</template>

<style scoped>
.docs {
  display: grid;
  gap: var(--sp-5);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.docs__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
/* CH-001 Pedram's look F2: the H4 title (15/20, 600), as "Details" and "The concept". */
.docs__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.docs__collection {
  display: grid;
  gap: var(--sp-3);
  min-width: 0;
}
.docs__collection + .docs__collection {
  padding-top: var(--sp-4);
  border-top: var(--hairline) solid var(--border);
}
.docs__collection-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.docs__collection-title {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.docs__upload {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  padding: var(--sp-2) var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  color: var(--text);
  font-size: var(--fs-sm);
  cursor: pointer;
}
.docs__upload:focus-within {
  box-shadow: var(--focus-ring);
}
.docs__upload--busy {
  opacity: 0.6;
  cursor: progress;
}
.docs__progress,
.docs__none {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.docs__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.docs__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
  padding: var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.docs__player {
  flex: 1 1 100%;
}
.docs__kind {
  flex: none;
  min-width: var(--sp-9);
  padding: var(--sp-1);
  border-radius: var(--r-sm);
  background: var(--card2);
  color: var(--text2);
  font-size: var(--fs-2xs);
  text-align: center;
}
.docs__body {
  display: grid;
  flex: 1 1 12rem;
  gap: var(--sp-1);
  min-width: 0;
}
.docs__name {
  overflow-wrap: anywhere;
  color: var(--text);
  font-size: var(--fs-md);
}
.docs__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
  overflow-wrap: anywhere;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.docs__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-1);
}
.docs__label-form {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
</style>
