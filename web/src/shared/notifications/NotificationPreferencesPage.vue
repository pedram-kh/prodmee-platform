<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeNotificationPreferencesShow,
  v1MeNotificationPreferencesUpdate,
  type UpdateNotificationPreferencesRequest,
} from '@/api/generated/prodmee'
import { PmButton, PmCard, PmPageHeader, PmSkeleton, useToast } from '@/shared/design-system'

/* Notification settings (P1-05, D6): per type, in the app and by email. */
interface Preference {
  type: string
  inApp: boolean
  email: boolean
}

const { t } = useI18n()
const toast = useToast()
const preferences = ref<Preference[] | null>(null)
const saving = ref(false)

onMounted(async () => {
  const response = await v1MeNotificationPreferencesShow()
  if (response.status === 200) preferences.value = response.data.data
})

async function save(): Promise<void> {
  if (!preferences.value) return
  saving.value = true
  try {
    const response = await v1MeNotificationPreferencesUpdate({
      preferences: preferences.value,
    } as UpdateNotificationPreferencesRequest)
    if (response.status === 200) toast.show(t('preferences.saved'), 'ok')
    else toast.show(t('errors.generic'), 'error')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page">
    <PmPageHeader :title="t('preferences.title')">
      <template #actions>
        <PmButton variant="primary" :loading="saving" data-test="preferences-save" @click="save">{{
          t('preferences.save')
        }}</PmButton>
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="!preferences" />
    <PmCard v-else :padded="false">
      <table class="prefs" data-test="preferences">
        <caption class="visually-hidden">
          {{
            t('preferences.title')
          }}
        </caption>
        <thead>
          <tr>
            <th scope="col">{{ t('preferences.type') }}</th>
            <th scope="col">{{ t('preferences.inApp') }}</th>
            <th scope="col">{{ t('preferences.email') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in preferences" :key="p.type" :data-test="`preference-${p.type}`">
            <th scope="row">{{ t(`preferences.types.${p.type}`) }}</th>
            <td>
              <input
                v-model="p.inApp"
                type="checkbox"
                class="prefs__check"
                :aria-label="`${t(`preferences.types.${p.type}`)}: ${t('preferences.inApp')}`"
                data-test="pref-in-app"
              />
            </td>
            <td>
              <input
                v-model="p.email"
                type="checkbox"
                class="prefs__check"
                :aria-label="`${t(`preferences.types.${p.type}`)}: ${t('preferences.email')}`"
                data-test="pref-email"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </PmCard>
  </div>
</template>

<style scoped>
.page {
  display: grid;
  gap: var(--sp-5);
}
.prefs {
  width: 100%;
  border-collapse: collapse;
}
.prefs th,
.prefs td {
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
  text-align: left;
}
.prefs thead th {
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.prefs tbody th {
  font-weight: var(--fw-regular);
}
.prefs__check {
  width: var(--sp-6);
  height: var(--sp-6);
  accent-color: var(--red);
}
</style>
