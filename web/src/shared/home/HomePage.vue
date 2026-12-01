<script setup lang="ts">
import { computed } from 'vue'
import { Inbox } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import DueThisWeek from '@/doors/tasks/DueThisWeek.vue'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { PmCard, PmEmptyState, PmNotice, PmPageHeader } from '@/shared/design-system'

// Home inside the shell: greeting, lost-access notice, and the "not in a company yet" state.
// The company switcher, language and sign-out live in the sidebar (P1 = A).
const { t } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
// CH-010 T3d: my tasks due this week, for the company's own owners, admins and members (T7).
const showTasks = computed(() => company.active !== null && company.active.role !== 'external')
</script>

<template>
  <div class="home">
    <PmPageHeader :title="t('home.title')" />

    <PmNotice v-if="company.lost" tone="warn" data-test="company-lost">
      {{ t('company.lost') }}
    </PmNotice>

    <PmCard>
      <h2 class="home__greeting" data-test="greeting">
        {{ t('home.greeting', { name: auth.user?.name ?? '' }) }}
      </h2>
      <p v-if="company.active" class="home__company" data-test="home-company">
        {{ company.active.name }} · {{ t(`roles.${company.active.role}`) }}
      </p>
    </PmCard>

    <DueThisWeek v-if="showTasks" />

    <PmNotice
      v-if="company.loaded && company.companies.length > 1 && !company.activeId"
      tone="info"
      data-test="choose-company"
    >
      {{ t('home.chooseCompany') }}
    </PmNotice>
    <PmCard v-if="company.loaded && company.companies.length === 0" data-test="no-company">
      <PmEmptyState :title="t('company.none.title')" :text="t('company.none.body')" :icon="Inbox" />
    </PmCard>
  </div>
</template>

<style scoped>
.home {
  display: grid;
  gap: var(--sp-6);
}
.home__greeting {
  font-size: var(--fs-xl);
  font-weight: var(--fw-bold);
}
.home__company {
  color: var(--text2);
}
</style>
