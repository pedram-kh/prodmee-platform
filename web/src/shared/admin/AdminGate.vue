<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ShieldCheck } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { PmCard, PmEmptyState, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import CodeForm from './CodeForm.vue'
import SecondFactorSetup from './SecondFactorSetup.vue'
import StepUpDialog from './StepUpDialog.vue'
import { useAdminStore } from './adminStore'

/*
 * Every admin page sits inside this gate (P1-07, D2, D5): until this device has passed the second
 * factor, it shows the setup or the code instead of the page, however the page was reached (its
 * address typed, a link, the menu). A person who is not a platform admin sees "not found": the API
 * answers 404 for them. P4 run 2 W3: the sections are items in the left menu under "Admin"
 * (NavMenu.vue); the tab row that was here is gone.
 */
defineProps<{ title: string }>()
const { t } = useI18n()
const admin = useAdminStore()
const settingUp = ref(false)

onMounted(async () => {
  await admin.load()
  // Setup stays on screen after confirmation, so the recovery codes can be read (shown once).
  settingUp.value = admin.status?.enrolled === false && admin.status.enrolmentOpen
})

const state = computed(() => {
  if (admin.access === 'unknown') return 'loading'
  if (admin.access === 'none' || admin.status === null) return 'none'
  if (settingUp.value) return 'setup'
  if (!admin.status.enrolled) return 'closed'
  return admin.passed() ? 'open' : 'verify'
})
</script>

<template>
  <div class="admin">
    <PmPageHeader :title="title" />
    <PmSkeleton v-if="state === 'loading'" :lines="3" />
    <PmEmptyState
      v-else-if="state === 'none'"
      :title="t('admin.notFound')"
      data-test="admin-not-found"
    />
    <PmCard v-else-if="state === 'setup'">
      <SecondFactorSetup @done="settingUp = false" />
    </PmCard>
    <PmEmptyState
      v-else-if="state === 'closed'"
      :icon="ShieldCheck"
      :title="t('secondFactor.closedTitle')"
      :text="t('secondFactor.closedText')"
      data-test="enrolment-closed"
    />
    <PmCard v-else-if="state === 'verify'">
      <h2 class="admin__verify-title">{{ t('secondFactor.verifyTitle') }}</h2>
      <p>{{ t('secondFactor.verifyText') }}</p>
      <CodeForm />
    </PmCard>
    <div v-else class="admin__open" data-test="admin-open">
      <slot />
      <StepUpDialog />
    </div>
  </div>
</template>

<style scoped>
.admin {
  display: grid;
  gap: var(--sp-5);
}
.admin__verify-title {
  margin: 0 0 var(--sp-2);
  font-size: var(--fs-lg);
}
.admin__open {
  display: contents;
}
</style>
