<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ShieldCheck } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { PmCard, PmEmptyState, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import CodeForm from './CodeForm.vue'
import SecondFactorSetup from './SecondFactorSetup.vue'
import StepUpDialog from './StepUpDialog.vue'
import { useAdminStore } from './adminStore'

/*
 * Every admin page sits inside this gate (P1-07, D2, D5). It shows the admin area's tabs and, until
 * this device has passed the second factor, the setup or the code instead of the page. A person who
 * is not a platform admin sees "not found": the API answers 404 for them.
 */
defineProps<{ title: string }>()
const { t } = useI18n()
const admin = useAdminStore()
const route = useRoute()
const settingUp = ref(false)

onMounted(async () => {
  await admin.load()
  // Setup stays on screen after confirmation, so the recovery codes can be read (shown once).
  settingUp.value = admin.status?.enrolled === false && admin.status.enrolmentOpen
})

const tabs = computed(() => [
  { to: '/admin/companies', label: t('admin.nav.companies'), test: 'admin-tab-companies' },
  { to: '/admin/users', label: t('admin.nav.users'), test: 'admin-tab-users' },
  { to: '/admin/usage', label: t('admin.nav.usage'), test: 'admin-tab-usage' },
  { to: '/admin/flags', label: t('admin.nav.flags'), test: 'admin-tab-flags' },
  { to: '/admin/activity', label: t('admin.nav.activity'), test: 'admin-tab-activity' },
  // P4 (P10 = A): stories, for moderation.
  { to: '/admin/stories', label: t('admin.nav.stories'), test: 'admin-tab-stories' },
])
/**
 * The tab of the section the page belongs to, whatever link led there (walk F6): a company's page
 * is under Companies, a user's under Users, even when opened from Usage. The routes are flat, so
 * the router's own active class does not cover the detail pages.
 */
function isCurrent(to: string): boolean {
  return route.path === to || route.path.startsWith(`${to}/`)
}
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
    <template v-else>
      <nav class="admin__tabs" :aria-label="t('admin.nav.label')">
        <RouterLink
          v-for="tab in tabs"
          :key="tab.to"
          :to="tab.to"
          class="admin__tab"
          :class="{ 'admin__tab--active': isCurrent(tab.to) }"
          active-class=""
          exact-active-class=""
          :aria-current="isCurrent(tab.to) ? 'page' : undefined"
          :data-test="tab.test"
          >{{ tab.label }}</RouterLink
        >
      </nav>
      <slot />
      <StepUpDialog />
    </template>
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
.admin__tabs {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
.admin__tab {
  padding: var(--sp-2) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  color: var(--text2);
  font-weight: var(--fw-semibold);
  text-decoration: none;
}
.admin__tab--active {
  border-color: var(--red);
  background: var(--red);
  color: var(--on-red);
}
</style>
