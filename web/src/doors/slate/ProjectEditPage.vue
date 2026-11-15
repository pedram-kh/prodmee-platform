<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsShow,
  v1ProjectsUpdate,
  type ProjectDetailResource,
  type ProjectRequest,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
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
import { budgetLabel, choiceBody, choiceValue, useSlateLabels } from './labels'
import { useChoiceOptions } from './useChoiceOptions'
import { useSlateStore } from './slateStore'

/*
 * Edit a project (prototype openEdit, 2532-2631), as a page: the one-pager's fields in the
 * prototype's order. The stage is moved on the board or with the Move menu, never here (D4).
 * Later chunks add the cover and auto-fill (P2-03), the owner and co-producing companies and access
 * (P2-02). An archived project cannot be edited (C3: its page says so).
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const company = useCompanyStore()
const slate = useSlateStore()
const labels = useSlateLabels()
const choices = useChoiceOptions()

const project = ref<ProjectDetailResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
const saving = ref(false)
const form = reactive({
  title: '',
  tagline: '',
  logline: '',
  format: '',
  genre: '',
  language: '',
  episodes: '',
  territory: '',
  origin: 'internal',
  budgetTier: '',
  concept: '',
  whyNow: '',
  references: '',
  participants: '',
  packaging: '',
  notes: '',
})
const id = computed(() => String(route.params.projectId ?? ''))

async function load(): Promise<void> {
  state.value = 'loading'
  await slate.load()
  const response = await v1ProjectsShow(id.value)
  if (response.status !== 200) {
    state.value = response.status === 404 || response.status === 403 ? 'missing' : 'error'
    return
  }
  const p = response.data.data
  project.value = p
  Object.assign(form, {
    title: p.title,
    tagline: p.tagline ?? '',
    logline: p.logline ?? '',
    format: choiceValue(p.format),
    genre: choiceValue(p.genre),
    language: p.language ?? '',
    episodes: p.episodes ?? '',
    territory: p.territory ?? '',
    origin: p.origin === 'external' ? 'external' : 'internal',
    budgetTier: p.budgetTier ?? '',
    concept: p.concept ?? '',
    whyNow: p.whyNow ?? '',
    references: p.references ?? '',
    participants: p.participants ?? '',
    packaging: p.packaging ?? '',
    notes: p.notes ?? '',
  })
  state.value = 'ready'
}
onMounted(load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void router.replace({ name: 'slate-board' })
  },
)

const origins = computed<SelectOption[]>(() =>
  ['internal', 'external'].map((c) => ({ value: c, label: labels.origin(c) })),
)
const budgets = computed<SelectOption[]>(() => [
  { value: '', label: '—' },
  ...(slate.meta?.budgetTiers ?? []).map((c) => ({ value: c, label: budgetLabel(c) })),
])

// P2-02 half 2 (D11, C10): a partner company never sees or sends origin and internal notes.
const internal = computed(() => project.value?.audience === 'internal')

async function save(): Promise<void> {
  if (!project.value) return
  saving.value = true
  fields.clear()
  const text = (v: string) => (v.trim() === '' ? null : v.trim())
  const body = {
    title: form.title.trim(),
    format: choiceBody(form.format),
    genre: choiceBody(form.genre),
    origin: form.origin,
    budgetTier: form.budgetTier || null,
    tagline: text(form.tagline),
    logline: text(form.logline),
    language: text(form.language),
    episodes: text(form.episodes),
    territory: text(form.territory),
    concept: text(form.concept),
    whyNow: text(form.whyNow),
    references: text(form.references),
    participants: text(form.participants),
    packaging: text(form.packaging),
    notes: text(form.notes),
  } as Record<string, unknown>
  if (!internal.value) {
    delete body['origin']
    delete body['notes']
  }
  const response = await v1ProjectsUpdate(project.value.id, body as unknown as ProjectRequest)
  saving.value = false
  if (response.status === 200) {
    toast.show(t('slate.project.saved'), 'ok')
    await router.push({ name: 'project', params: { projectId: project.value.id } })
    return
  }
  fields.set(response.data)
  if (!fields.has())
    toast.show(t(response.status === 409 ? 'errors.projectArchived' : 'errors.generic'), 'error')
}
</script>

<template>
  <div class="edit">
    <PmPageHeader :title="t('slate.project.editTitle', { title: project?.title ?? '' })" />
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('slate.project.notFound')"
      :text="t('slate.project.notFoundText')"
      data-test="project-missing"
    />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('slate.project.loadFailed')
    }}</PmNotice>
    <PmNotice v-else-if="project?.archivedAt" tone="warn" data-test="edit-archived">{{
      t('slate.project.archivedNoEdit')
    }}</PmNotice>
    <PmCard v-else-if="project">
      <form class="edit__form" data-test="edit-form" @submit.prevent="save">
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.title')"
          :error="fields.error('title')"
          required
        >
          <PmInput v-model="form.title" data-test="edit-title" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.tagline')"
          :error="fields.error('tagline')"
        >
          <PmInput v-model="form.tagline" data-test="edit-tagline" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.logline')"
          :error="fields.error('logline')"
        >
          <PmTextarea v-model="form.logline" :rows="2" data-test="edit-logline" />
        </PmField>
        <PmField
          :label="t('slate.project.fields.format')"
          :error="fields.anyUnder('format')"
          required
        >
          <PmSelect
            v-model="form.format"
            :options="choices.formats(project.format)"
            data-test="edit-format"
          />
        </PmField>
        <PmField :label="t('slate.project.fields.genre')" :error="fields.anyUnder('genre')">
          <PmSelect
            v-model="form.genre"
            :options="choices.genres(project.genre)"
            data-test="edit-genre"
          />
        </PmField>
        <PmField :label="t('slate.project.fields.language')" :error="fields.error('language')">
          <PmInput v-model="form.language" data-test="edit-language" />
        </PmField>
        <PmField :label="t('slate.project.fields.episodes')" :error="fields.error('episodes')">
          <PmInput v-model="form.episodes" data-test="edit-episodes" />
        </PmField>
        <PmField :label="t('slate.project.fields.territory')" :error="fields.error('territory')">
          <PmInput v-model="form.territory" data-test="edit-territory" />
        </PmField>
        <PmField
          v-if="internal"
          :label="t('slate.project.fields.origin')"
          :error="fields.error('origin')"
        >
          <PmSelect v-model="form.origin" :options="origins" data-test="edit-origin" />
        </PmField>
        <PmField :label="t('slate.project.fields.budgetTier')" :error="fields.error('budgetTier')">
          <PmSelect v-model="form.budgetTier" :options="budgets" data-test="edit-budget" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.concept')"
          :error="fields.error('concept')"
        >
          <PmTextarea v-model="form.concept" data-test="edit-concept" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.whyNow')"
          :error="fields.error('whyNow')"
        >
          <PmTextarea v-model="form.whyNow" :rows="3" data-test="edit-why-now" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.references')"
          :hint="t('slate.project.hints.references')"
          :error="fields.error('references')"
        >
          <PmInput v-model="form.references" data-test="edit-references" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.participants')"
          :error="fields.error('participants')"
        >
          <PmTextarea v-model="form.participants" :rows="3" data-test="edit-participants" />
        </PmField>
        <PmField
          class="edit__wide"
          :label="t('slate.project.fields.packaging')"
          :error="fields.error('packaging')"
        >
          <PmTextarea v-model="form.packaging" :rows="3" data-test="edit-packaging" />
        </PmField>
        <PmField
          v-if="internal"
          class="edit__wide"
          :label="t('slate.project.fields.notes')"
          :error="fields.error('notes')"
        >
          <PmTextarea v-model="form.notes" :rows="3" data-test="edit-notes" />
        </PmField>
        <div class="edit__actions edit__wide">
          <PmButton variant="ghost" :to="{ name: 'project', params: { projectId: project.id } }">{{
            t('ui.cancel')
          }}</PmButton>
          <PmButton type="submit" variant="primary" :loading="saving" data-test="edit-save">{{
            t('slate.project.save')
          }}</PmButton>
        </div>
      </form>
    </PmCard>
  </div>
</template>

<style scoped>
.edit {
  display: grid;
  gap: var(--sp-5);
  max-width: var(--form-w);
}
.edit__form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-5);
}
.edit__wide {
  grid-column: 1 / -1;
}
.edit__actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  .edit__form {
    grid-template-columns: 1fr;
  }
}
</style>
