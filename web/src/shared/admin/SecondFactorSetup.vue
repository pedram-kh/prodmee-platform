<script setup lang="ts">
import { onMounted, ref } from 'vue'
import QRCode from 'qrcode'
import { useI18n } from 'vue-i18n'

import { PmButton, PmField, PmInput, PmNotice } from '@/shared/design-system'
import { useAdminStore } from './adminStore'

/*
 * Setting up the second factor (P1-07, D5; P5 = A): the QR code (drawn in the browser by `qrcode`
 * from the otpauth:// URI) and the key as text, then a first code. The ten recovery codes are shown
 * once, after confirmation; nothing here is stored. Works with any authenticator app that reads
 * TOTP (SHA-1, 6 digits, 30 seconds).
 */
const emit = defineEmits<{ done: [] }>()
const { t } = useI18n()
const admin = useAdminStore()
const secret = ref<string | null>(null)
const qr = ref<string | null>(null)
const code = ref('')
const error = ref<string | null>(null)
const busy = ref(false)
const recoveryCodes = ref<string[] | null>(null)

onMounted(async () => {
  const result = await admin.enrol()
  if (typeof result === 'string') {
    error.value = result
    return
  }
  secret.value = result.secret
  qr.value = await QRCode.toDataURL(result.uri, { margin: 1, width: 220 })
})

async function confirm(): Promise<void> {
  if (busy.value || code.value.trim() === '') return
  busy.value = true
  const result = await admin.confirm(code.value)
  busy.value = false
  if (typeof result === 'string') {
    error.value = result
    return
  }
  recoveryCodes.value = result
  secret.value = null
  qr.value = null
}
</script>

<template>
  <section class="setup" data-test="second-factor-setup">
    <template v-if="recoveryCodes">
      <h2 class="setup__title">{{ t('secondFactor.recoveryTitle') }}</h2>
      <p>{{ t('secondFactor.recoveryText') }}</p>
      <ul class="setup__codes" data-test="recovery-codes">
        <li v-for="c in recoveryCodes" :key="c">
          <code>{{ c }}</code>
        </li>
      </ul>
      <PmButton variant="primary" data-test="recovery-saved" @click="emit('done')">{{
        t('secondFactor.recoverySaved')
      }}</PmButton>
    </template>
    <template v-else>
      <h2 class="setup__title">{{ t('secondFactor.setupTitle') }}</h2>
      <p>{{ t('secondFactor.setupText') }}</p>
      <img
        v-if="qr"
        :src="qr"
        :alt="t('secondFactor.qrAlt')"
        class="setup__qr"
        width="220"
        height="220"
      />
      <p v-if="secret">
        {{ t('secondFactor.keyLabel') }}
        <code class="setup__key" data-test="second-factor-key">{{ secret }}</code>
      </p>
      <form class="setup__form" @submit.prevent="confirm">
        <PmField :label="t('secondFactor.code')" :hint="t('secondFactor.codeHint')">
          <PmInput
            v-model="code"
            inputmode="numeric"
            autocomplete="one-time-code"
            data-test="second-factor-code"
          />
        </PmField>
        <PmNotice v-if="error" tone="error" data-test="second-factor-error">{{
          t(`secondFactor.errors.${error}`, t('secondFactor.errors.second_factor_invalid'))
        }}</PmNotice>
        <PmButton
          type="submit"
          variant="primary"
          :loading="busy"
          data-test="second-factor-confirm"
          >{{ t('secondFactor.confirm') }}</PmButton
        >
      </form>
    </template>
  </section>
</template>

<style scoped>
.setup {
  display: grid;
  gap: var(--sp-4);
  max-width: 34rem;
}
.setup__title {
  margin: 0;
  font-size: var(--fs-lg);
}
.setup__qr {
  border-radius: var(--r);
  background: var(--white);
}
.setup__key {
  font-family: var(--font-mono);
  word-break: break-all;
}
.setup__form {
  display: grid;
  gap: var(--sp-4);
}
.setup__codes {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr));
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
  /* Recovery codes: codes keep the code font (CH-001 part 4). */
  font-family: var(--font-mono);
}
</style>
