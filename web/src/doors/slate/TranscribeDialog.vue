<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsDocumentsTranscribe,
  v1ProjectsDocumentsTranscription,
  type TranscriptionResource,
} from '@/api/generated/prodmee'
import { PmButton, PmDialog, PmNotice, PmSkeleton } from '@/shared/design-system'
import { usd } from '@/shared/sicala/usd'

/*
 * Transcribe a scanned PDF with Sícala (P2-06 C-S4, QC9 = A): the cost first (from this month's
 * Sícala limit, or the company's own key), then Start. It runs in the background, 12 pages at a time;
 * the documents list shows its progress, and "Transcribed by AI" when done. A stopped one (the limit
 * reached, or an error) resumes where it stopped.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ projectId: string; documentId: string; name: string }>()
const emit = defineEmits<{ started: [] }>()
const { t, locale } = useI18n()

const estimate = ref<TranscriptionResource | null>(null)
const failed = ref(false)
const starting = ref(false)
const refusal = ref<string | null>(null)

watch(
  open,
  async (isOpen) => {
    if (!isOpen) return
    estimate.value = null
    failed.value = false
    refusal.value = null
    const response = await v1ProjectsDocumentsTranscription(props.projectId, props.documentId)
    if (response.status === 200) estimate.value = response.data.data
    else failed.value = true
  },
  { immediate: true },
)

const resuming = computed(
  () => estimate.value?.status === 'paused' || estimate.value?.status === 'failed',
)

async function start(): Promise<void> {
  starting.value = true
  const response = await v1ProjectsDocumentsTranscribe(props.projectId, props.documentId)
  starting.value = false
  if (response.status === 202) {
    open.value = false
    emit('started')
    return
  }
  // The estimate already names why it cannot start; a refusal here is a race (another start, the
  // limit reached meanwhile): say so, and the list shows the state on reload.
  refusal.value = t('documents.transcribe.refused')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('documents.transcribe.title')"
    size="sm"
    :busy="!estimate && !failed"
    data-test="transcribe-dialog"
  >
    <PmSkeleton v-if="!estimate && !failed" :lines="3" />
    <PmNotice v-else-if="failed" tone="error">{{ t('errors.generic') }}</PmNotice>
    <div v-else-if="estimate" class="transcribe">
      <p class="transcribe__lead">
        {{ t('documents.transcribe.lead', { name, pages: estimate.pages }, estimate.pages) }}
      </p>
      <!-- CH-007 F7: the amount only when the company sees Sícala's costs; else the share. -->
      <p v-if="estimate.micros !== undefined" class="transcribe__cost" data-test="transcribe-cost">
        {{ t('documents.transcribe.cost', { cost: usd(estimate.micros, locale) }) }}
        <template v-if="estimate.remainingMicros === null">{{
          t('documents.transcribe.ownKey')
        }}</template>
        <template v-else-if="estimate.remainingMicros !== undefined">{{
          t('documents.transcribe.left', { left: usd(estimate.remainingMicros, locale) })
        }}</template>
      </p>
      <p v-else class="transcribe__cost" data-test="transcribe-cost">
        <template v-if="typeof estimate.percentOfAllowance === 'number'">{{
          t('documents.transcribe.percent', { percent: estimate.percentOfAllowance })
        }}</template>
        <template v-else>{{ t('documents.transcribe.ownKey') }}</template>
      </p>
      <p class="transcribe__note">{{ t('documents.transcribe.note') }}</p>
      <PmNotice v-if="estimate.reason" tone="warn" data-test="transcribe-reason">{{
        t(`documents.transcribe.reasons.${estimate.reason}`)
      }}</PmNotice>
      <PmNotice v-if="refusal" tone="error">{{ refusal }}</PmNotice>
      <div class="transcribe__actions">
        <PmButton variant="ghost" @click="open = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          variant="primary"
          :disabled="estimate.reason !== null"
          :loading="starting"
          data-test="transcribe-start"
          @click="start"
          >{{
            resuming ? t('documents.transcribe.resume') : t('documents.transcribe.start')
          }}</PmButton
        >
      </div>
    </div>
  </PmDialog>
</template>

<style scoped>
.transcribe {
  display: grid;
  gap: var(--sp-4);
}
.transcribe p {
  margin: 0;
}
.transcribe__cost {
  font-weight: var(--fw-semibold);
}
.transcribe__note {
  color: var(--text3);
  font-size: var(--fs-sm);
}
.transcribe__actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--sp-3);
}
</style>
