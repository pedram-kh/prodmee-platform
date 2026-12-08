<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
  ArrowDown,
  ArrowUp,
  Download,
  ExternalLink,
  Lock,
  Pencil,
  Trash2,
  Upload,
} from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeStoriesDocumentsDestroy,
  v1MeStoriesDocumentsIndex,
  v1MeStoriesDocumentsLink,
  v1MeStoriesDocumentsUpdate,
  type DocumentKind,
  type MaterialUpdateRequest,
  type StoryDocumentResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmIcon,
  PmInput,
  PmNotice,
  PmSelect,
  PmSkeleton,
  PmSwitch,
  useConfirm,
  useToast,
  type StatusKey,
} from '@/shared/design-system'
import { acceptFor } from '@/doors/slate/useDocumentUpload'
import { KINDS, MATERIAL_TYPES, fileSize, openLink, useContentLabels } from './content'
import { useStoryUpload } from './useStoryUpload'

/*
 * P4: a story's materials as its writer sees them (prototype wMaterialsHTML and the submit form's
 * materials, N5160–5166, N5197–5214): each with its name, kind, Public/Gated, order and file state;
 * the writer uploads documents and videos, renames, changes the kind, switches Public/Gated, moves
 * up and down, removes (confirmed) and opens. `editable` false: the list only, with Open.
 *
 * P4 walk fixes Z2 (Pedram, 2026-12-08): on a new story (no id yet) the upload is there from the start;
 * choosing a file first asks `ensureStory` to save the draft (the editor refuses without a title and
 * marks it), then uploads to the saved story. Nothing uploads if the draft is not saved.
 */
const props = defineProps<{
  storyId: string | null
  editable: boolean
  ensureStory?: () => Promise<string | null>
}>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const labels = useContentLabels()
const sid = ref<string | null>(props.storyId)
watch(
  () => props.storyId,
  (id) => {
    if (id !== null) sid.value = id
  },
)
const upload = useStoryUpload(() => sid.value ?? '')

const materials = ref<StoryDocumentResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>(props.storyId === null ? 'ready' : 'loading')
const editing = ref<string | null>(null)
const draftName = ref('')
const busy = ref<string | null>(null)
const accept = acceptFor(MATERIAL_TYPES)
const kindOptions = computed(() => KINDS.map((k) => ({ value: k, label: labels.kind(k) })))
const uploading = computed(
  () => upload.phase.value === 'uploading' || upload.phase.value === 'processing',
)

async function load(): Promise<void> {
  if (sid.value === null) return
  const response = await v1MeStoriesDocumentsIndex(sid.value)
  if (response.status === 200) {
    materials.value = response.data.data
    state.value = 'ready'
  } else state.value = 'error'
}
onMounted(load)
watch(sid, load)

// A material still being checked: the list is read again every few seconds until it is not.
let poll: ReturnType<typeof setInterval> | undefined
watch(materials, (list) => {
  const checking = list.some((m) => m.status === 'processing')
  if (checking && poll === undefined) poll = setInterval(load, 3000)
  if (!checking && poll !== undefined) {
    clearInterval(poll)
    poll = undefined
  }
})
onUnmounted(() => clearInterval(poll))

function baseName(name: string): string {
  const dot = name.lastIndexOf('.')
  return (dot > 0 ? name.slice(0, dot) : name).slice(0, 120)
}

async function choose(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  // Z2: a new story is saved as a draft first; without it nothing uploads.
  if (sid.value === null) {
    const id = props.ensureStory ? await props.ensureStory() : null
    if (id === null) return
    sid.value = id
  }
  const isVideo = /\.(mp4|mov)$/i.test(file.name)
  // New materials start gated (the safe side); the writer opens them up with the switch.
  const done = await upload.upload(file, {
    name: baseName(file.name),
    kind: isVideo ? 'video' : 'other',
    visibility: 'gated',
  })
  if (done) {
    toast.show(t('content.materials.uploaded', { name: file.name }), 'ok')
    upload.reset()
  }
  await load()
}

async function resumeUpload(): Promise<void> {
  if (await upload.resume()) {
    toast.show(t('video.uploaded'), 'ok')
    upload.reset()
  }
  await load()
}

function uploadError(): string {
  const e = upload.error.value
  if (!e) return ''
  if (e === 'rejected')
    return t(
      `documents.rejected.${upload.reason.value ?? 'failed'}`,
      t('documents.rejected.failed'),
    )
  return t(`content.materials.errors.${e}`)
}

async function change(m: StoryDocumentResource, body: MaterialUpdateRequest): Promise<boolean> {
  busy.value = m.id
  const response = await v1MeStoriesDocumentsUpdate(sid.value!, m.id, body)
  busy.value = null
  const ok = response.status === 204
  if (!ok)
    toast.show(
      errorCode(response.data) === 'story_not_editable'
        ? t('content.errors.story_not_editable')
        : t('errors.generic'),
      'error',
    )
  await load()
  return ok
}

async function setPublic(m: StoryDocumentResource, on: boolean): Promise<void> {
  if (await change(m, { visibility: on ? 'public' : 'gated' }))
    toast.show(
      t(on ? 'content.materials.nowPublic' : 'content.materials.nowGated', { name: m.name }),
      'ok',
    )
}

function startRename(m: StoryDocumentResource): void {
  editing.value = m.id
  draftName.value = m.name
}

async function saveName(m: StoryDocumentResource): Promise<void> {
  const name = draftName.value.trim()
  editing.value = null
  if (name && name !== m.name) await change(m, { name })
}

async function remove(m: StoryDocumentResource): Promise<void> {
  const ok = await confirm({
    title: t('content.materials.removeTitle'),
    message: t('content.materials.removeConfirm', { name: m.name }),
    confirmLabel: t('content.materials.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1MeStoriesDocumentsDestroy(sid.value!, m.id)
  if (response.status === 204) toast.show(t('content.materials.removed', { name: m.name }), 'ok')
  else
    toast.show(
      errorCode(response.data) === 'story_not_editable'
        ? t('content.errors.story_not_editable')
        : t('errors.generic'),
      'error',
    )
  await load()
}

async function open(m: StoryDocumentResource, download: boolean): Promise<void> {
  const response = await v1MeStoriesDocumentsLink(
    sid.value!,
    m.id,
    download ? { download: true } : undefined,
  )
  if (response.status !== 200) {
    toast.show(t('content.materials.openFailed'), 'error')
    await load()
    return
  }
  openLink(response.data.data.url, download)
}

function meta(m: StoryDocumentResource): string {
  return [
    labels.kind(m.kind),
    m.fileName,
    fileSize(m.sizeBytes, locale.value),
    m.pages ? t('documents.pages', { count: Number(m.pages) }, Number(m.pages)) : null,
  ]
    .filter(Boolean)
    .join(' · ')
}

function stateKey(m: StoryDocumentResource): StatusKey | null {
  if (m.status === 'processing') return 'material.processing'
  if (m.status === 'rejected') return 'material.rejected'
  if (m.status === 'missing') return 'material.missing'
  return null
}
</script>

<template>
  <section class="mats" data-test="story-materials">
    <header class="mats__head">
      <h2 class="mats__title">{{ t('content.materials.writerTitle') }} · {{ materials.length }}</h2>
      <label v-if="editable" class="mats__upload" :class="{ 'mats__upload--busy': uploading }">
        <PmIcon :icon="Upload" />
        <span>{{ t('content.materials.upload') }}</span>
        <input
          type="file"
          class="visually-hidden"
          :accept="accept"
          :disabled="uploading"
          data-test="material-upload"
          @change="choose"
        />
      </label>
    </header>
    <p v-if="uploading" class="mats__progress" role="status" data-test="material-progress">
      {{
        upload.phase.value === 'uploading'
          ? t('content.materials.uploading', { percent: upload.progress.value })
          : t('content.materials.checking')
      }}
    </p>
    <PmNotice v-if="upload.error.value" tone="error" data-test="material-upload-error">
      {{ uploadError() }}
      <PmButton
        v-if="upload.resumable.value"
        size="sm"
        variant="ghost"
        data-test="material-upload-resume"
        @click="resumeUpload"
        >{{ t('video.resume') }}</PmButton
      >
    </PmNotice>
    <PmSkeleton v-if="state === 'loading'" :lines="2" />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.materials.loadFailed')
    }}</PmNotice>
    <p v-else-if="materials.length === 0" class="mats__empty" data-test="materials-empty">
      {{ t('content.materials.empty') }}
    </p>
    <ul v-else class="mats__list">
      <li
        v-for="(m, index) in materials"
        :key="m.id"
        class="mats__row"
        data-test="material"
        :data-material="m.id"
      >
        <div class="mats__body">
          <form v-if="editing === m.id" class="mats__rename" @submit.prevent="saveName(m)">
            <PmInput
              v-model="draftName"
              :aria-label="t('content.materials.name')"
              maxlength="120"
              data-test="material-name-input"
            />
            <PmButton type="submit" size="sm" data-test="material-name-save">{{
              t('content.materials.save')
            }}</PmButton>
            <PmButton size="sm" variant="ghost" @click="editing = null">{{
              t('content.materials.cancel')
            }}</PmButton>
          </form>
          <span v-else class="mats__name" data-test="material-name">{{ m.name }}</span>
          <span class="mats__meta">{{ meta(m) }}</span>
          <span v-if="m.status === 'rejected' && m.reason" class="mats__reason">{{
            t(`documents.rejected.${m.reason}`, t('documents.rejected.failed'))
          }}</span>
        </div>
        <div class="mats__controls">
          <PmBadge v-if="stateKey(m)" :status="stateKey(m)!" data-test="material-state" />
          <template v-if="editable">
            <PmSelect
              :model-value="m.kind"
              :options="kindOptions"
              size="sm"
              :aria-label="t('content.materials.kindOf', { name: m.name })"
              data-test="material-kind"
              @update:model-value="(k) => change(m, { kind: k as DocumentKind })"
            />
            <PmSwitch
              :model-value="m.visibility === 'public'"
              :label="t('content.visibility.public')"
              :busy="busy === m.id"
              data-test="material-visibility"
              @update:model-value="(on) => setPublic(m, on)"
            />
          </template>
          <PmBadge
            v-else
            :status="m.visibility === 'public' ? 'material.public' : 'material.gated'"
            data-test="material-visibility-badge"
          />
          <PmButton
            v-if="m.status === 'ready'"
            size="sm"
            variant="ghost"
            :icon="ExternalLink"
            icon-only
            :label="t('content.materials.openNamed', { name: m.name })"
            data-test="material-open"
            @click="open(m, false)"
          />
          <PmButton
            v-if="m.status === 'ready'"
            size="sm"
            variant="ghost"
            :icon="Download"
            icon-only
            :label="t('content.materials.downloadNamed', { name: m.name })"
            data-test="material-download"
            @click="open(m, true)"
          />
          <template v-if="editable">
            <PmButton
              size="sm"
              variant="ghost"
              :icon="Pencil"
              icon-only
              :label="t('content.materials.renameNamed', { name: m.name })"
              data-test="material-rename"
              @click="startRename(m)"
            />
            <PmButton
              size="sm"
              variant="ghost"
              :icon="ArrowUp"
              icon-only
              :disabled="index === 0"
              :label="t('content.materials.moveUp', { name: m.name })"
              data-test="material-up"
              @click="change(m, { move: 'up' })"
            />
            <PmButton
              size="sm"
              variant="ghost"
              :icon="ArrowDown"
              icon-only
              :disabled="index === materials.length - 1"
              :label="t('content.materials.moveDown', { name: m.name })"
              data-test="material-down"
              @click="change(m, { move: 'down' })"
            />
            <PmButton
              size="sm"
              variant="ghost"
              :icon="Trash2"
              icon-only
              :label="t('content.materials.removeNamed', { name: m.name })"
              data-test="material-remove"
              @click="remove(m)"
            />
          </template>
        </div>
      </li>
    </ul>
    <p class="mats__note">
      <PmIcon :icon="Lock" size="sm" />
      <span>{{ t('content.materials.noteWriter') }}</span>
    </p>
  </section>
</template>

<style scoped>
.mats {
  display: grid;
  gap: var(--sp-4);
}
.mats__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.mats__title {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.mats__upload {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  padding: var(--sp-2) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
  cursor: pointer;
}
.mats__upload:hover {
  border-color: var(--red);
}
.mats__upload:focus-within {
  box-shadow: var(--focus-ring);
}
.mats__upload--busy {
  cursor: progress;
  opacity: 0.6;
}
.mats__progress,
.mats__empty {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.mats__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.mats__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r);
  background: var(--card2);
}
.mats__body {
  display: grid;
  flex: 1 1 14rem;
  gap: var(--sp-1);
  min-width: 0;
}
.mats__rename {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
.mats__name {
  overflow-wrap: anywhere;
  font-weight: var(--fw-semibold);
}
.mats__meta,
.mats__reason {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.mats__reason {
  color: var(--text2);
}
.mats__controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
}
.mats__note {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
