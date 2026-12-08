<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1MeStoriesPublish,
  v1MeStoriesShow,
  v1MeStoriesStore,
  v1MeStoriesUpdate,
  type StoryRequest,
  type StoryResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmButton,
  PmCard,
  PmEmptyState,
  PmField,
  PmInput,
  PmNotice,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmTextarea,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { codeOptions } from '@/shared/profile/displayNames'
import StageMeter from './StageMeter.vue'
import StoryMaterials from './StoryMaterials.vue'
import { LANGUAGE_CODES, STAGES, STAGE_PERCENT, useContentLabels } from './content'

/*
 * P4: submit content and edit a story (prototype wSubmitHTML, N5189–5224): the fields in the
 * prototype's order, "Save draft" and "Publish content" (a draft can be saved first, P3 = A). P4 walk
 * fixes Z2 (Pedram 2026-12-08): the materials and their upload are there from the start; choosing a
 * file on a new story saves the draft first (a title is enough; without one the title is marked and
 * nothing uploads), as the prototype's submit form shows its materials at once. A story that may not be edited
 * (optioned, or unpublished by Prodmee) shows a notice and no edit controls.
 */
const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const labels = useContentLabels()

const id = computed(() => (route.params.storyId ? String(route.params.storyId) : null))
const story = ref<StoryResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>(id.value ? 'loading' : 'ready')
const saving = ref<'draft' | 'publish' | null>(null)
const refusal = ref<string | null>(null)
const form = reactive({
  title: '',
  format: 'series',
  genre: '',
  language: locale.value,
  logline: '',
  tagline: '',
  concept: '',
  whyNow: '',
  references: '',
  productionStage: 'concept',
})

function fill(s: StoryResource): void {
  Object.assign(form, {
    title: s.title,
    format: s.format,
    genre: s.genre ?? '',
    language: s.language,
    logline: s.logline ?? '',
    tagline: s.tagline ?? '',
    concept: s.concept ?? '',
    whyNow: s.whyNow ?? '',
    references: s.references ?? '',
    productionStage: s.productionStage,
  })
}

async function load(): Promise<void> {
  if (!id.value) {
    story.value = null
    state.value = 'ready'
    return
  }
  if (story.value?.id === id.value) return
  state.value = 'loading'
  const response = await v1MeStoriesShow(id.value)
  if (response.status !== 200) {
    state.value = (response.status as number) === 404 ? 'missing' : 'error'
    return
  }
  story.value = response.data.data
  fill(story.value)
  state.value = 'ready'
}
onMounted(load)
watch(id, load)

// P4 run 3 (V4): the visible options, and the story's own value even if the admin hid it since.
const formats = computed<SelectOption[]>(() => labels.options('format', story.value?.format))
const genres = computed<SelectOption[]>(() => [
  { value: '', label: '—' },
  ...labels.options('genre', story.value?.genre),
])
const languages = computed<SelectOption[]>(() =>
  codeOptions('language', locale.value).filter((o) => LANGUAGE_CODES.includes(o.value)),
)
const stages = computed<SelectOption[]>(() =>
  STAGES.map((s) => ({ value: s, label: `${labels.stage(s)} · ${STAGE_PERCENT[s]}%` })),
)

/** A new story, a draft, or one its writer withdrew can be published (again). */
const publishable = computed(
  () =>
    !story.value ||
    story.value.status === 'draft' ||
    (story.value.status === 'withdrawn' && !story.value.withdrawnByProdmee),
)
const published = computed(
  () => story.value !== null && ['available', 'negotiating'].includes(story.value.status),
)

function body(): StoryRequest {
  const text = (v: string) => (v.trim() === '' ? null : v.trim())
  return {
    title: form.title.trim(),
    format: form.format as StoryRequest['format'],
    genre: (form.genre || null) as StoryRequest['genre'],
    language: form.language as StoryRequest['language'],
    logline: text(form.logline),
    tagline: text(form.tagline),
    concept: text(form.concept),
    whyNow: text(form.whyNow),
    references: text(form.references),
    productionStage: form.productionStage as StoryRequest['productionStage'],
  }
}

/** Saves the form (creates the story the first time); the story, or null with the errors shown. */
async function store(): Promise<StoryResource | null> {
  fields.clear()
  refusal.value = null
  const response = story.value
    ? await v1MeStoriesUpdate(story.value.id, body())
    : await v1MeStoriesStore(body())
  if (response.status === 200 || response.status === 201) {
    story.value = (response.data as { data: StoryResource }).data
    return story.value
  }
  fields.set(response.data)
  if (!fields.has()) refusal.value = errorCode(response.data) ?? 'generic'
  return null
}

async function saveDraft(): Promise<void> {
  saving.value = 'draft'
  const created = !story.value
  const saved = await store()
  saving.value = null
  if (!saved) return
  toast.show(t(published.value ? 'content.editor.savedChanges' : 'content.editor.saved'), 'ok')
  if (created) await router.replace({ name: 'write-story-edit', params: { storyId: saved.id } })
}

/**
 * Z2: the story's id for an upload, saving a new story as a draft first. Without a title the title
 * field is marked and focused, and nothing is saved; a refused save shows its errors as Save draft does.
 */
async function ensureStory(): Promise<string | null> {
  if (story.value) return story.value.id
  if (form.title.trim() === '') {
    refusal.value = null
    fields.errors.value = { title: t('content.editor.titleFirst') }
    document.querySelector<HTMLInputElement>('[data-test="story-title"]')?.focus()
    return null
  }
  saving.value = 'draft'
  const saved = await store()
  saving.value = null
  if (!saved) return null
  toast.show(t('content.editor.saved'), 'ok')
  await router.replace({ name: 'write-story-edit', params: { storyId: saved.id } })
  return saved.id
}

async function publish(): Promise<void> {
  saving.value = 'publish'
  const created = !story.value
  const saved = await store()
  if (!saved) {
    saving.value = null
    return
  }
  if (created) await router.replace({ name: 'write-story-edit', params: { storyId: saved.id } })
  const response = await v1MeStoriesPublish(saved.id)
  saving.value = null
  if (response.status === 200) {
    toast.show(t('content.editor.published', { title: saved.title }), 'ok')
    await router.push({ name: 'write-story', params: { storyId: saved.id } })
    return
  }
  refusal.value =
    response.status === 429 ? 'publish_limit' : (errorCode(response.data) ?? 'generic')
}

const refusalText = computed(() => {
  switch (refusal.value) {
    case null:
      return ''
    case 'story_not_publishable':
      return t('content.editor.needsTitleLogline')
    case 'story_not_editable':
      return t('content.errors.story_not_editable')
    case 'publish_limit':
      return t('content.editor.publishLimit')
    default:
      return t('errors.generic')
  }
})
const backTo = computed(() =>
  story.value ? { name: 'write-story', params: { storyId: story.value.id } } : { name: 'write' },
)
</script>

<template>
  <div class="editor">
    <PmPageHeader
      :title="
        story ? t('content.editor.editTitle', { title: story.title }) : t('content.editor.newTitle')
      "
    />
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('content.story.notFound')"
      data-test="story-missing"
    />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.story.loadFailed')
    }}</PmNotice>
    <template v-else-if="story && !story.editable">
      <PmNotice tone="warn" data-test="story-not-editable">{{
        t('content.errors.story_not_editable')
      }}</PmNotice>
      <div>
        <PmButton :to="backTo">{{ t('content.editor.backToStory') }}</PmButton>
      </div>
    </template>
    <template v-else>
      <PmNotice tone="info">{{ t('content.editor.intro') }}</PmNotice>
      <PmCard>
        <form class="editor__form" data-test="story-form" novalidate @submit.prevent="saveDraft">
          <h2 class="editor__section editor__wide">{{ t('content.editor.theContent') }}</h2>
          <PmField
            class="editor__wide"
            :label="t('content.fields.title')"
            :error="fields.error('title')"
            required
          >
            <PmInput
              v-model="form.title"
              maxlength="200"
              :placeholder="t('content.placeholders.title')"
              data-test="story-title"
            />
          </PmField>
          <PmField :label="t('content.fields.format')" :error="fields.error('format')" required>
            <PmSelect v-model="form.format" :options="formats" data-test="story-format" />
          </PmField>
          <PmField :label="t('content.fields.genre')" :error="fields.error('genre')">
            <PmSelect v-model="form.genre" :options="genres" data-test="story-genre" />
          </PmField>
          <PmField
            class="editor__wide"
            :label="t('content.fields.logline')"
            :hint="t('content.editor.loglineHint')"
            :error="fields.error('logline')"
          >
            <PmTextarea
              v-model="form.logline"
              :rows="2"
              maxlength="500"
              :placeholder="t('content.placeholders.logline')"
              data-test="story-logline"
            />
          </PmField>
          <PmField
            class="editor__wide"
            :label="t('content.fields.tagline')"
            :error="fields.error('tagline')"
          >
            <PmInput
              v-model="form.tagline"
              maxlength="200"
              :placeholder="t('content.placeholders.tagline')"
              data-test="story-tagline"
            />
          </PmField>
          <PmField
            class="editor__wide"
            :label="t('content.fields.concept')"
            :error="fields.error('concept')"
          >
            <PmTextarea
              v-model="form.concept"
              :rows="4"
              maxlength="5000"
              :placeholder="t('content.placeholders.concept')"
              data-test="story-concept"
            />
          </PmField>
          <PmField :label="t('content.fields.whyNow')" :error="fields.error('whyNow')">
            <PmTextarea
              v-model="form.whyNow"
              :rows="2"
              maxlength="2000"
              :placeholder="t('content.placeholders.whyNow')"
              data-test="story-why-now"
            />
          </PmField>
          <PmField :label="t('content.fields.references')" :error="fields.error('references')">
            <PmInput
              v-model="form.references"
              maxlength="500"
              :placeholder="t('content.placeholders.references')"
              data-test="story-references"
            />
          </PmField>
          <PmField :label="t('content.fields.language')" :error="fields.error('language')" required>
            <PmSelect v-model="form.language" :options="languages" data-test="story-language" />
          </PmField>
          <PmField
            :label="t('content.fields.productionStage')"
            :error="fields.error('productionStage')"
          >
            <PmSelect v-model="form.productionStage" :options="stages" data-test="story-stage" />
          </PmField>
          <div class="editor__wide">
            <StageMeter :stage="form.productionStage" />
          </div>
          <PmNotice
            v-if="refusal"
            class="editor__wide"
            tone="error"
            role="alert"
            data-test="story-refusal"
            >{{ refusalText }}</PmNotice
          >
          <div class="editor__actions editor__wide">
            <PmButton variant="ghost" :to="backTo">{{ t('content.editor.cancel') }}</PmButton>
            <PmButton
              type="submit"
              :variant="publishable ? 'secondary' : 'primary'"
              :loading="saving === 'draft'"
              :disabled="saving !== null"
              data-test="story-save"
              >{{
                published ? t('content.editor.saveChanges') : t('content.editor.saveDraft')
              }}</PmButton
            >
            <PmButton
              v-if="publishable"
              variant="primary"
              :loading="saving === 'publish'"
              :disabled="saving !== null"
              data-test="story-publish"
              @click="publish"
              >{{ t('content.editor.publish') }}</PmButton
            >
          </div>
        </form>
      </PmCard>
      <PmCard>
        <StoryMaterials
          :story-id="story?.id ?? null"
          :editable="true"
          :ensure-story="ensureStory"
        />
      </PmCard>
    </template>
  </div>
</template>

<style scoped>
.editor {
  display: grid;
  gap: var(--sp-5);
  max-width: var(--form-w);
}
.editor__form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-5);
}
.editor__wide {
  grid-column: 1 / -1;
}
.editor__section {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.editor__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  .editor__form {
    grid-template-columns: 1fr;
  }
}
</style>
