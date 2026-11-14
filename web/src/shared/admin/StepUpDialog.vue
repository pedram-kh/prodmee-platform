<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmDialog } from '@/shared/design-system'
import CodeForm from './CodeForm.vue'
import { useAdminStore } from './adminStore'

/*
 * Step-up (P1-07, P3 = A): a sensitive action needs a code entered in the last 15 minutes. The
 * action is retried once the code is accepted (adminStore.act); closing the dialog cancels it.
 */
const { t } = useI18n()
const admin = useAdminStore()
const open = computed({
  get: () => admin.prompt !== null,
  set: (value: boolean) => {
    if (!value) admin.settlePrompt(false)
  },
})
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('secondFactor.stepUpTitle')"
    :description="t('secondFactor.stepUpText')"
    size="sm"
    initial-focus="[data-test='second-factor-code']"
  >
    <CodeForm @passed="admin.settlePrompt(true)" />
  </PmDialog>
</template>
