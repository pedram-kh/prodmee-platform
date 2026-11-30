<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { v1ProjectsStore, type ProjectRequest } from '@/api/generated/prodmee'
import {
  PmButton,
  PmDialog,
  PmField,
  PmInput,
  PmSelect,
  PmTextarea,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { budgetLabel, choiceBody, useSlateLabels } from './labels'
import { useChoiceOptions } from './useChoiceOptions'

/*
 * New project (prototype openNew / createProject, 1797-1827): title (required), logline, format,
 * genre, origin, budget, in a dialog. It starts at Idea and opens the project's page (P6 = A).
 * P2-04 re-walk STOP: the format list comes from /slate/meta. Until it has arrived the required
 * Formato select is empty, and a Create pressed then was refused by the browser's own check (no
 * request, focus moved to Formato). So Create waits for the lists, and the dialog says it is busy.
 */
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const fields = useFieldErrors()
const labels = useSlateLabels()
const choices = useChoiceOptions()
const saving = ref(false)
const ready = choices.ready
const form = reactive({
  title: '',
  logline: '',
  format: 'c:series',
  genre: '',
  origin: 'internal',
  budget: '',
  productionType: 'proprietary',
})

watch(open, (value) => {
  if (value) {
    Object.assign(form, {
      title: '',
      logline: '',
      format: 'c:series',
      genre: '',
      origin: 'internal',
      budget: '',
      productionType: 'proprietary',
    })
    fields.clear()
  }
})

// CH-009 F11b: the production type (Proprietary by default).
const productionTypes = computed<SelectOption[]>(() =>
  ['proprietary', 'coproduction', 'service'].map((c) => ({
    value: c,
    label: t(`slate.productionType.${c}`),
  })),
)
const origins = computed<SelectOption[]>(() =>
  ['internal', 'external'].map((c) => ({ value: c, label: labels.origin(c) })),
)
const budgets = computed<SelectOption[]>(() => [
  { value: '', label: '—' },
  ...['0_1m', '1_3m', '3_5m', '5_10m', '10_20m', '20m_plus'].map((c) => ({
    value: c,
    label: budgetLabel(c),
  })),
])

async function create(): Promise<void> {
  if (!ready.value) return
  saving.value = true
  fields.clear()
  const body = {
    title: form.title.trim(),
    format: choiceBody(form.format),
    genre: choiceBody(form.genre),
    origin: form.origin,
    budgetTier: form.budget || null,
    productionType: form.productionType,
    logline: form.logline.trim() || null,
  } as unknown as ProjectRequest
  const response = await v1ProjectsStore(body)
  saving.value = false
  if (response.status === 201) {
    open.value = false
    toast.show(t('slate.project.created', { title: response.data.data.title }), 'ok')
    await router.push({ name: 'project', params: { projectId: response.data.data.id } })
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('slate.project.new')"
    :description="t('slate.project.newHint')"
    initial-focus="[data-test='new-title']"
    :busy="!ready"
  >
    <form class="new" data-test="new-project-form" @submit.prevent="create">
      <PmField :label="t('slate.project.fields.title')" :error="fields.error('title')" required>
        <PmInput v-model="form.title" data-test="new-title" />
      </PmField>
      <PmField :label="t('slate.project.fields.logline')" :error="fields.error('logline')">
        <PmTextarea v-model="form.logline" :rows="2" data-test="new-logline" />
      </PmField>
      <div class="new__row">
        <PmField
          :label="t('slate.project.fields.format')"
          :error="fields.anyUnder('format')"
          required
        >
          <PmSelect v-model="form.format" :options="choices.formats(null)" data-test="new-format" />
        </PmField>
        <PmField :label="t('slate.project.fields.genre')" :error="fields.anyUnder('genre')">
          <PmSelect v-model="form.genre" :options="choices.genres(null)" data-test="new-genre" />
        </PmField>
        <PmField :label="t('slate.project.fields.origin')" :error="fields.error('origin')">
          <PmSelect v-model="form.origin" :options="origins" data-test="new-origin" />
        </PmField>
        <PmField :label="t('slate.project.fields.budgetTier')" :error="fields.error('budgetTier')">
          <PmSelect v-model="form.budget" :options="budgets" data-test="new-budget" />
        </PmField>
        <PmField :label="t('slate.productionType.label')" :error="fields.error('productionType')">
          <PmSelect
            v-model="form.productionType"
            :options="productionTypes"
            data-test="new-production-type"
          />
        </PmField>
      </div>
      <div class="new__actions">
        <PmButton variant="ghost" @click="open = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          variant="primary"
          :loading="saving || !ready"
          data-test="new-create"
          >{{ t('slate.project.create') }}</PmButton
        >
      </div>
    </form>
  </PmDialog>
</template>

<style scoped>
.new {
  display: grid;
  gap: var(--sp-5);
}
.new__row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-5);
}
.new__actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  .new__row {
    grid-template-columns: 1fr;
  }
}
</style>
