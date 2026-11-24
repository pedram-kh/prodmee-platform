<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { KeyRound, RefreshCw } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1CompanyPartnerCodeRotate, v1CompanyPartnerCodeShow } from '@/api/generated/prodmee'
import { PmButton, PmCard, PmNotice, useConfirm, useToast } from '@/shared/design-system'

/*
 * Settings → partner code (P2-02 half 2, D7, P5 = A; not in the prototype, which ticks any company
 * with no consent): owners and admins give this code to a company that wants to co-produce with
 * them; nobody can search for companies. Rotating it makes the old one stop working.
 */
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const code = ref<string | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref(false)

async function load(): Promise<void> {
  const response = await v1CompanyPartnerCodeShow()
  if (response.status === 200) {
    code.value = response.data.data.code
    state.value = 'ready'
  } else state.value = 'error'
}
onMounted(load)

async function rotate(): Promise<void> {
  if (code.value) {
    const ok = await confirm({
      title: t('partners.code.rotateTitle'),
      message: t('partners.code.rotateConfirm'),
      confirmLabel: t('partners.code.rotate'),
      danger: true,
    })
    if (!ok) return
  }
  busy.value = true
  const response = await v1CompanyPartnerCodeRotate()
  busy.value = false
  if (response.status === 200) {
    code.value = response.data.data.code
    toast.show(t('partners.code.made'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <PmCard data-test="partner-code">
    <h2 class="code__title">{{ t('partners.code.title') }}</h2>
    <p class="code__text">{{ t('partners.code.text') }}</p>
    <PmNotice v-if="state === 'error'" tone="error">{{ t('partners.code.loadFailed') }}</PmNotice>
    <p v-else-if="code" class="code__value code" data-test="partner-code-value">{{ code }}</p>
    <PmButton
      :icon="code ? RefreshCw : KeyRound"
      :loading="busy"
      :disabled="state !== 'ready'"
      data-test="partner-code-rotate"
      @click="rotate"
      >{{ code ? t('partners.code.rotate') : t('partners.code.make') }}</PmButton
    >
  </PmCard>
</template>

<style scoped>
.code__title {
  margin: 0 0 var(--sp-2);
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
}
.code__text {
  margin: 0 0 var(--sp-4);
  color: var(--text2);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
}
.code__value {
  margin: 0 0 var(--sp-4);
  color: var(--white);
  font-size: var(--fs-xl);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  user-select: all;
}
</style>
