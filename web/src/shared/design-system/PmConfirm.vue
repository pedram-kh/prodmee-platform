<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import PmButton from './PmButton.vue'
import PmDialog from './PmDialog.vue'
import { confirmState, settleConfirm } from './confirm'

// Hosts useConfirm() requests (P7 = A, C2): a small dialog with confirm and cancel.
const { t } = useI18n()
const open = computed({
  get: () => confirmState.pending !== null,
  set: (value: boolean) => {
    if (!value) settleConfirm(false)
  },
})
</script>

<template>
  <PmDialog
    v-if="confirmState.pending"
    v-model:open="open"
    :title="confirmState.pending.title"
    size="sm"
    initial-focus="[data-test='confirm-cancel']"
  >
    <p class="pm-confirm__message">{{ confirmState.pending.message }}</p>
    <template #footer>
      <PmButton data-test="confirm-cancel" @click="settleConfirm(false)">
        {{ confirmState.pending.cancelLabel ?? t('ui.cancel') }}
      </PmButton>
      <PmButton
        :variant="confirmState.pending.danger ? 'danger' : 'primary'"
        data-test="confirm-ok"
        @click="settleConfirm(true)"
      >
        {{ confirmState.pending.confirmLabel }}
      </PmButton>
    </template>
  </PmDialog>
</template>

<style scoped>
.pm-confirm__message {
  color: var(--text2);
}
</style>
