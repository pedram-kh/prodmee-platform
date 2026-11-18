<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1BuyersStore,
  v1PitchesDestroy,
  v1PitchesStore,
  v1PitchesUpdate,
  type BuyerResource,
  type PitchRequestStatus,
  type PitchResource,
  type ProjectResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmButton,
  PmCombobox,
  PmDialog,
  PmField,
  PmInput,
  PmSelect,
  PmTextarea,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'

/*
 * A pitch (prototype 1900–1994; P2-04, QA12): a project, a buyer (or "+ Add new buyer…"), the
 * status, the last contact date and "Next step / notes". On an existing pitch: save and delete.
 * Walk F6: the project and the buyer are searchable (PmCombobox): a company has many of each.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{
  pitch: PitchResource | null
  projects: ProjectResource[]
  buyers: BuyerResource[]
  statuses: string[]
}>()
const emit = defineEmits<{ saved: []; buyerAdded: [] }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()
const saving = ref(false)
const NEW = '__new__'
const form = reactive({
  projectId: '',
  buyerId: '',
  newBuyer: '',
  status: 'preparing',
  lastContactOn: '',
  nextStep: '',
})

watch(open, (value) => {
  if (!value) return
  fields.clear()
  const p = props.pitch
  Object.assign(form, {
    projectId: p?.project.id ?? props.projects[0]?.id ?? '',
    buyerId: p?.buyer.id ?? props.buyers[0]?.id ?? NEW,
    newBuyer: '',
    status: p?.status ?? 'preparing',
    lastContactOn: p?.lastContactOn ?? '',
    nextStep: p?.nextStep ?? '',
  })
})

const projectOptions = computed<SelectOption[]>(() =>
  props.projects.map((p) => ({ value: p.id, label: p.title })),
)
const buyerOptions = computed<SelectOption[]>(() => [
  ...props.buyers.map((b) => ({ value: b.id, label: b.platform })),
  { value: NEW, label: t('sales.buyers.addNew') },
])
const statusOptions = computed<SelectOption[]>(() =>
  props.statuses.map((s) => ({ value: s, label: t(`sales.status.${s}`) })),
)

async function buyerId(): Promise<string | null> {
  if (form.buyerId !== NEW) return form.buyerId
  const name = form.newBuyer.trim()
  if (name === '') {
    fields.set({ error: { fields: { buyerId: [t('sales.buyers.nameRequired')] } } })
    return null
  }
  const created = await v1BuyersStore({ platform: name })
  if (created.status === 201) {
    emit('buyerAdded')
    return created.data.data.id
  }
  // DA-T12: the name exists already; pick that buyer.
  const existing = props.buyers.find((b) => b.platform.toLowerCase() === name.toLowerCase())
  if (errorCode(created.data) === 'buyer_exists' && existing) return existing.id
  fields.set(created.data)
  return null
}

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  try {
    const buyer = await buyerId()
    if (!buyer) return
    const body = {
      buyerId: buyer,
      status: form.status as PitchRequestStatus,
      lastContactOn: form.lastContactOn || null,
      nextStep: form.nextStep || null,
    }
    const response = props.pitch
      ? await v1PitchesUpdate(props.pitch.id, body)
      : await v1PitchesStore({ ...body, projectId: form.projectId })
    if ((response.status as number) === 200 || (response.status as number) === 201) {
      toast.show(t('sales.pitch.saved'), 'ok')
      open.value = false
      emit('saved')
      return
    }
    fields.set(response.data)
    if (!fields.has()) toast.show(t(`errors.${errorCode(response.data) ?? 'generic'}`), 'error')
  } finally {
    saving.value = false
  }
}

async function remove(): Promise<void> {
  if (!props.pitch) return
  const yes = await confirm({
    title: t('sales.pitch.deleteTitle'),
    message: t('sales.pitch.deleteText', {
      project: props.pitch.project.title,
      buyer: props.pitch.buyer.platform,
    }),
    confirmLabel: t('sales.pitch.delete'),
    danger: true,
  })
  if (!yes) return
  const response = await v1PitchesDestroy(props.pitch.id)
  if (response.status === 204) {
    open.value = false
    emit('saved')
  } else toast.show(t(`errors.${errorCode(response.data) ?? 'generic'}`), 'error')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="pitch ? t('sales.pitch.edit') : t('sales.pitch.new')"
    data-test="pitch-dialog"
  >
    <form class="pitch-form" @submit.prevent="save">
      <PmField
        v-if="!pitch"
        :label="t('sales.pitch.project')"
        :error="fields.error('projectId')"
        required
      >
        <PmCombobox
          v-model="form.projectId"
          :options="projectOptions"
          :placeholder="t('combo.search')"
          data-test="pitch-project"
        />
      </PmField>
      <PmField :label="t('sales.pitch.buyer')" :error="fields.error('buyerId')" required>
        <PmCombobox
          v-model="form.buyerId"
          :options="buyerOptions"
          :placeholder="t('combo.search')"
          data-test="pitch-buyer"
        />
      </PmField>
      <PmField
        v-if="form.buyerId === NEW"
        :label="t('sales.buyers.platform')"
        :error="fields.error('platform')"
        required
      >
        <PmInput v-model="form.newBuyer" data-test="pitch-new-buyer" />
      </PmField>
      <PmField :label="t('sales.pitch.status')" :error="fields.error('status')">
        <PmSelect v-model="form.status" :options="statusOptions" data-test="pitch-status-field" />
      </PmField>
      <PmField :label="t('sales.pitch.lastContact')" :error="fields.error('lastContactOn')">
        <PmInput v-model="form.lastContactOn" type="date" data-test="pitch-last-contact" />
      </PmField>
      <PmField :label="t('sales.pitch.nextStep')" :error="fields.error('nextStep')">
        <PmTextarea v-model="form.nextStep" :rows="3" data-test="pitch-next-step" />
      </PmField>
      <div class="pitch-form__actions">
        <PmButton
          v-if="pitch?.can.delete"
          variant="danger"
          data-test="pitch-delete"
          @click="remove"
          >{{ t('sales.pitch.delete') }}</PmButton
        >
        <PmButton variant="ghost" @click="open = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton type="submit" variant="primary" :loading="saving" data-test="pitch-save">{{
          t('ui.save')
        }}</PmButton>
      </div>
    </form>
  </PmDialog>
</template>

<style scoped>
.pitch-form {
  display: grid;
  gap: var(--sp-4);
}
.pitch-form__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--sp-3);
}
</style>
