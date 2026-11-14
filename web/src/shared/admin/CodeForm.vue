<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmButton, PmField, PmInput, PmNotice } from '@/shared/design-system'
import { useAdminStore } from './adminStore'

/*
 * A code from the authenticator app, or a recovery code (P1-07, D5). Emits `passed` once this
 * device is verified. Wrong codes show the API's reason; five in a row lock it for 15 minutes.
 */
const emit = defineEmits<{ passed: [] }>()
const { t } = useI18n()
const admin = useAdminStore()
const code = ref('')
const recovery = ref(false)
const error = ref<string | null>(null)
const busy = ref(false)

async function submit(): Promise<void> {
  if (busy.value || code.value.trim() === '') return
  busy.value = true
  error.value = await admin.verify(code.value, recovery.value)
  busy.value = false
  if (error.value === null) {
    code.value = ''
    emit('passed')
  }
}
</script>

<template>
  <form class="code-form" data-test="second-factor-form" @submit.prevent="submit">
    <PmField
      :label="recovery ? t('secondFactor.recoveryCode') : t('secondFactor.code')"
      :hint="recovery ? t('secondFactor.recoveryHint') : t('secondFactor.codeHint')"
    >
      <PmInput
        v-model="code"
        :inputmode="recovery ? 'text' : 'numeric'"
        autocomplete="one-time-code"
        data-test="second-factor-code"
      />
    </PmField>
    <PmNotice v-if="error" tone="error" data-test="second-factor-error">{{
      t(`secondFactor.errors.${error}`, t('secondFactor.errors.second_factor_invalid'))
    }}</PmNotice>
    <div class="code-form__actions">
      <PmButton type="submit" variant="primary" :loading="busy" data-test="second-factor-submit">{{
        t('secondFactor.verify')
      }}</PmButton>
      <PmButton variant="ghost" data-test="second-factor-recovery" @click="recovery = !recovery">{{
        recovery ? t('secondFactor.useApp') : t('secondFactor.useRecovery')
      }}</PmButton>
    </div>
  </form>
</template>

<style scoped>
.code-form {
  display: grid;
  gap: var(--sp-4);
  max-width: 28rem;
}
.code-form__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
</style>
