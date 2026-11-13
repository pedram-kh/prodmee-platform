<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import {
  v1CompanyMembersProfile,
  v1ProfilesShow,
  type ProfileResource,
} from '@/api/generated/prodmee'
import { PmCard, PmEmptyState, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import ProfileView from './ProfileView.vue'

/*
 * Another person's profile (P1-04, D8, P7 = A). Two routes: /people/:userId reads the platform
 * route (yours, or public); /team/:memberId reads the company route (a colleague's, whatever its
 * visibility; externals are refused, C1). Anything not visible shows "not available".
 */
const { t } = useI18n()
const route = useRoute()
const profile = ref<ProfileResource | null>(null)
const missing = ref(false)

async function load(): Promise<void> {
  profile.value = null
  missing.value = false
  const memberId = route.params.memberId
  const userId = route.params.userId
  const response =
    typeof memberId === 'string'
      ? await v1CompanyMembersProfile(memberId)
      : await v1ProfilesShow(typeof userId === 'string' ? userId : '')
  if (response.status === 200) profile.value = response.data.data
  else missing.value = true
}

onMounted(load)
watch(() => route.fullPath, load)
</script>

<template>
  <div class="person">
    <PmPageHeader :title="profile?.displayName ?? t('profile.view')" />
    <PmCard v-if="missing" data-test="profile-missing">
      <PmEmptyState :title="t('profile.notFound')" />
    </PmCard>
    <PmSkeleton v-else-if="!profile" />
    <ProfileView v-else :profile="profile" />
  </div>
</template>

<style scoped>
.person {
  display: grid;
  gap: var(--sp-5);
}
</style>
