<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1ShowcasesStore,
  v1ShowcasesUpdate,
  type ProjectResource,
  type ShowcaseResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmButton,
  PmCombobox,
  PmDialog,
  PmField,
  PmInput,
  PmSwitch,
  PmTextarea,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { endOfLocalDay, localDate } from './shareDates'

/*
 * A showcase (P2-04; prototype 3982-4068): a title, an optional note, the projects in the order
 * they were ticked, "share documents" (off unless turned on, C1) and an optional expiry. Only the
 * company's own live projects the person sees are offered (DA-T14; the server refuses others).
 * Walk F6: the projects are a searchable multi-select (PmCombobox): type to filter, the chosen ones
 * are numbered, removable chips in the order chosen, which is the showcase's order.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ showcase: ShowcaseResource | null; projects: ProjectResource[] }>()
const emit = defineEmits<{ saved: [] }>()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const saving = ref(false)
const form = reactive({
  title: '',
  note: '',
  projectIds: [] as string[],
  shareDocuments: false,
  expiry: '',
})
const today = computed(() => localDate(new Date()))

watch(open, (value) => {
  if (!value) return
  fields.clear()
  const s = props.showcase
  Object.assign(form, {
    title: s?.title ?? '',
    note: s?.note ?? '',
    projectIds: s?.projects.map((p) => p.id) ?? [],
    shareDocuments: s?.shareDocuments ?? false,
    expiry: s?.expiresAt ? localDate(new Date(s.expiresAt)) : '',
  })
})

// The person's projects, plus any already in the showcase (kept by title even if no longer offered).
const choices = computed<SelectOption[]>(() => {
  const offered = props.projects.map((p) => ({ value: p.id, label: p.title }))
  const extra = (props.showcase?.projects ?? [])
    .filter((p) => !offered.some((o) => o.value === p.id))
    .map((p) => ({ value: p.id, label: p.title }))
  return [...offered, ...extra]
})

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  const body = {
    title: form.title,
    note: form.note || null,
    projectIds: form.projectIds,
    shareDocuments: form.shareDocuments,
    expiresAt: form.expiry ? endOfLocalDay(form.expiry) : null,
  }
  const response = props.showcase
    ? await v1ShowcasesUpdate(props.showcase.id, body)
    : await v1ShowcasesStore(body)
  saving.value = false
  if (response.status === 200 || response.status === 201) {
    toast.show(t('showcases.saved'), 'ok')
    open.value = false
    emit('saved')
    return
  }
  if (response.status === 403 || errorCode(response.data) === 'project_archived') {
    toast.show(t('showcases.projectRefused'), 'error')
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="showcase ? t('showcases.edit') : t('showcases.new')"
    :description="t('showcases.description')"
    data-test="showcase-dialog"
  >
    <form class="showcase-form" @submit.prevent="save">
      <PmField :label="t('showcases.titleField')" :error="fields.error('title')" required>
        <PmInput v-model="form.title" data-test="showcase-title" />
      </PmField>
      <PmField
        :label="t('showcases.note')"
        :hint="t('showcases.noteHint')"
        :error="fields.error('note')"
      >
        <PmTextarea v-model="form.note" :rows="2" data-test="showcase-note" />
      </PmField>
      <PmField
        :label="t('showcases.projects')"
        :hint="t('showcases.projectsHint')"
        :error="fields.error('projectIds')"
        required
      >
        <PmCombobox
          v-model:selected="form.projectIds"
          multiple
          :options="choices"
          :placeholder="t('combo.search')"
          data-test="showcase-projects"
        />
      </PmField>
      <div class="showcase-form__setting">
        <PmSwitch
          v-model="form.shareDocuments"
          :label="t('share.documents')"
          data-test="showcase-documents"
        />
        <p class="showcase-form__hint">{{ t('share.documentsHint') }}</p>
      </div>
      <PmField
        :label="t('share.expiry')"
        :hint="t('share.expiryHint')"
        :error="fields.error('expiresAt')"
      >
        <PmInput v-model="form.expiry" type="date" :min="today" data-test="showcase-expiry" />
      </PmField>
      <div class="showcase-form__actions">
        <PmButton variant="ghost" @click="open = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          variant="primary"
          :loading="saving"
          :disabled="form.projectIds.length === 0"
          data-test="showcase-save"
          >{{ t('ui.save') }}</PmButton
        >
      </div>
    </form>
  </PmDialog>
</template>

<style scoped>
.showcase-form {
  display: grid;
  gap: var(--sp-4);
}
.showcase-form__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.showcase-form__setting {
  display: grid;
  gap: var(--sp-2);
}
.showcase-form__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--sp-3);
}
</style>
