<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { PmButton } from '@/shared/design-system'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import CenteredPage from '@/shared/layout/CenteredPage.vue'
import { useProfileStore } from '@/shared/profile/profileStore'

/*
 * CH-012 (H2b): a person who is only a writer, while `content.enabled` is off. The Content door does
 * not exist yet: one plain page, and sign out. Their stories and offers are kept; when the flag is
 * on, the door is back as it was.
 */
const { t } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
const profile = useProfileStore()
const router = useRouter()

async function signOut(): Promise<void> {
  await auth.logout()
  company.reset()
  profile.reset()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <CenteredPage :title="t('content.unavailable.title')">
    <p class="unavailable__text" data-test="content-unavailable">
      {{ t('content.unavailable.text') }}
    </p>
    <PmButton variant="primary" data-test="content-unavailable-signout" @click="signOut">{{
      t('userMenu.signOut')
    }}</PmButton>
  </CenteredPage>
</template>

<style scoped>
.unavailable__text {
  margin: 0 0 var(--sp-5);
  color: var(--text2);
}
</style>
