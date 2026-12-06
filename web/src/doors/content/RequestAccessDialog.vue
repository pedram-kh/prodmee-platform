<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1ContentStoriesRequests } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmCheckbox, PmDialog, PmNotice } from '@/shared/design-system'

/*
 * P4 run 2: asking the writer for a story's gated materials (prototype ctRequestAccess, N4914–4920;
 * Clearance Q4): the confidentiality note must be ticked before the request goes. The writer then
 * grants or declines it.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ storyId: string; title: string; company: string }>()
const emit = defineEmits<{ sent: [] }>()
const { t } = useI18n()

const ticked = ref(false)
const busy = ref(false)
const refusal = ref<string | null>(null)
watch(open, (now) => {
  if (now) {
    ticked.value = false
    refusal.value = null
  }
})

async function send(): Promise<void> {
  if (!ticked.value) return
  busy.value = true
  refusal.value = null
  const response = await v1ContentStoriesRequests(props.storyId, { acknowledged: true })
  busy.value = false
  if (response.status === 201) {
    open.value = false
    emit('sent')
    return
  }
  const code = errorCode(response.data)
  refusal.value =
    response.status === 429
      ? t('errors.rateLimited')
      : code === 'access_exists' || code === 'own_story'
        ? t(`content.errors.${code}`)
        : t('errors.generic')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('content.access.dialogTitle')"
    :description="t('content.access.dialogText', { company, title })"
    size="sm"
  >
    <div class="request" data-test="request-dialog">
      <PmCheckbox
        v-model="ticked"
        :label="t('content.access.acknowledge')"
        data-test="request-acknowledge"
      />
      <PmNotice v-if="refusal" tone="error" data-test="request-refusal">{{ refusal }}</PmNotice>
    </div>
    <template #footer>
      <PmButton data-test="request-cancel" @click="open = false">{{
        t('content.access.cancel')
      }}</PmButton>
      <PmButton
        variant="primary"
        :disabled="!ticked"
        :loading="busy"
        data-test="request-send"
        @click="send"
        >{{ t('content.access.send') }}</PmButton
      >
    </template>
  </PmDialog>
</template>

<style scoped>
.request {
  display: grid;
  gap: var(--sp-4);
}
</style>
