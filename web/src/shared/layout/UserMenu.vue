<script setup lang="ts">
import { computed } from 'vue'
import { Bell, ChevronRight, KeyRound, Languages, LogOut, ShieldCheck } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { PmAvatar, PmIcon, PmMenu, type MenuItem } from '@/shared/design-system'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { useProfileStore } from '@/shared/profile/profileStore'
import { SUPPORTED_LOCALES, type AppLocale } from '@/i18n'

/*
 * The user row (prototype .sb-user-row, lines 39-41) opens the account menu: email, language,
 * sign out (D5, P1 = A).
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
const profile = useProfileStore()
const router = useRouter()

const name = computed(() => auth.user?.name ?? '')
const items = computed<MenuItem[]>(() => [
  ...SUPPORTED_LOCALES.map((code, i) => ({
    key: `locale:${code}`,
    label: t(`locale.${code}`),
    icon: i === 0 ? Languages : undefined,
    current: locale.value === code,
  })),
  // P1-05 (D10): notification settings and your sign-in history.
  {
    key: 'notifications',
    label: t('userMenu.notificationSettings'),
    icon: Bell,
    separatorBefore: true,
  },
  { key: 'signins', label: t('userMenu.signIns'), icon: KeyRound },
  // P1-07 (D6): your devices and your companies.
  { key: 'security', label: t('userMenu.security'), icon: ShieldCheck },
  { key: 'signout', label: t('userMenu.signOut'), icon: LogOut, separatorBefore: true },
])

async function onSelect(key: string): Promise<void> {
  if (key.startsWith('locale:')) {
    const next = key.slice('locale:'.length) as AppLocale
    locale.value = next
    await auth.updateMe({ locale: next })
    return
  }
  if (key === 'notifications') {
    await router.push({ name: 'notification-settings' })
    return
  }
  if (key === 'signins') {
    await router.push({ name: 'sign-ins' })
    return
  }
  if (key === 'security') {
    await router.push({ name: 'security' })
    return
  }
  if (key === 'signout') {
    await auth.logout()
    company.reset()
    profile.reset()
    await router.replace({ name: 'login' })
  }
}
</script>

<template>
  <PmMenu :items="items" :heading="auth.user?.email" @select="onSelect">
    <template #trigger>
      <!-- The accessible name keeps the visible text (WCAG 2.5.3, label in name). -->
      <button type="button" class="user" data-test="user-menu">
        <span class="visually-hidden">{{ t('userMenu.label') }}:</span>
        <PmAvatar :name="name" :src="profile.photo?.sm" size="sm" />
        <span class="user__text">
          <span class="user__name">{{ name }}</span>
          <span v-if="company.active" class="user__role">{{
            t(`roles.${company.active.role}`)
          }}</span>
        </span>
        <PmIcon :icon="ChevronRight" size="sm" class="user__chevron" />
      </button>
    </template>
  </PmMenu>
</template>

<style scoped>
.user {
  display: flex;
  align-items: center;
  gap: var(--sp-4);
  width: 100%;
  padding: var(--sp-4) var(--sp-5);
  border: 0;
  border-bottom: var(--hairline) solid var(--border);
  background: transparent;
  text-align: left;
  cursor: pointer;
}
.user:hover {
  background: var(--card);
}
.user__text {
  display: grid;
  flex: 1;
  min-width: 0;
}
.user__name {
  overflow: hidden;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.user__role {
  color: var(--text3);
  font-size: var(--fs-2xs);
}
.user__chevron {
  color: var(--text3);
}
</style>
