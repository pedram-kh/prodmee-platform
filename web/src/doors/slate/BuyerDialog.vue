<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1BuyersDestroy,
  v1BuyersStore,
  v1BuyersUpdate,
  type BuyerResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmDialog, PmField, PmInput, PmTextarea, useToast } from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'

/*
 * A buyer (prototype 1997–2053; P2-04, QA11, DA-T12): platform, contact, role, territory, notes.
 * Owners and admins delete a buyer without pitches; with pitches the API says so (409).
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ buyer: BuyerResource | null }>()
const emit = defineEmits<{ saved: [] }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()
const saving = ref(false)
const form = reactive({ platform: '', contact: '', contactRole: '', territory: '', notes: '' })

watch(open, (value) => {
  if (!value) return
  fields.clear()
  const b = props.buyer
  Object.assign(form, {
    platform: b?.platform ?? '',
    contact: b?.contact ?? '',
    contactRole: b?.contactRole ?? '',
    territory: b?.territory ?? '',
    notes: b?.notes ?? '',
  })
})

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  const body = {
    platform: form.platform,
    contact: form.contact || null,
    contactRole: form.contactRole || null,
    territory: form.territory || null,
    notes: form.notes || null,
  }
  const response = props.buyer
    ? await v1BuyersUpdate(props.buyer.id, body)
    : await v1BuyersStore(body)
  saving.value = false
  if (response.status === 200 || response.status === 201) {
    toast.show(t('sales.buyers.saved'), 'ok')
    open.value = false
    emit('saved')
    return
  }
  if (errorCode(response.data) === 'buyer_exists') {
    fields.set({ error: { fields: { platform: [t('errors.buyer_exists')] } } })
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(): Promise<void> {
  if (!props.buyer) return
  const yes = await confirm({
    title: t('sales.buyers.deleteTitle'),
    message: t('sales.buyers.deleteText', { name: props.buyer.platform }),
    confirmLabel: t('sales.buyers.delete'),
    danger: true,
  })
  if (!yes) return
  const response = await v1BuyersDestroy(props.buyer.id)
  if (response.status === 204) {
    open.value = false
    emit('saved')
  } else toast.show(t(`errors.${errorCode(response.data) ?? 'generic'}`), 'error')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="buyer ? t('sales.buyers.edit') : t('sales.buyers.new')"
    data-test="buyer-dialog"
  >
    <form class="buyer-form" @submit.prevent="save">
      <PmField :label="t('sales.buyers.platform')" :error="fields.error('platform')" required>
        <PmInput v-model="form.platform" data-test="buyer-platform" />
      </PmField>
      <PmField :label="t('sales.buyers.contact')" :error="fields.error('contact')">
        <PmInput v-model="form.contact" data-test="buyer-contact" />
      </PmField>
      <PmField :label="t('sales.buyers.contactRole')" :error="fields.error('contactRole')">
        <PmInput v-model="form.contactRole" data-test="buyer-role" />
      </PmField>
      <PmField :label="t('sales.buyers.territory')" :error="fields.error('territory')">
        <PmInput v-model="form.territory" data-test="buyer-territory" />
      </PmField>
      <PmField :label="t('sales.buyers.notes')" :error="fields.error('notes')">
        <PmTextarea v-model="form.notes" :rows="3" data-test="buyer-notes" />
      </PmField>
      <div class="buyer-form__actions">
        <PmButton
          v-if="buyer?.can.delete"
          variant="danger"
          data-test="buyer-delete"
          @click="remove"
          >{{ t('sales.buyers.delete') }}</PmButton
        >
        <PmButton variant="ghost" @click="open = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton type="submit" variant="primary" :loading="saving" data-test="buyer-save">{{
          t('ui.save')
        }}</PmButton>
      </div>
    </form>
  </PmDialog>
</template>

<style scoped>
.buyer-form {
  display: grid;
  gap: var(--sp-4);
}
.buyer-form__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--sp-3);
}
</style>
