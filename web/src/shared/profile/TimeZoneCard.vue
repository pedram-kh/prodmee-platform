<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { useAuthStore } from '@/shared/auth/authStore'
import {
  PmCard,
  PmField,
  PmNotice,
  PmSelect,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { timeZones } from './timeZone'

/*
 * CH-010 P3, K5: the person's time zone, on My profile. It decides when "due tomorrow" notices go
 * out (08:00 there), what "overdue" means and the times on the calendar. Without one, UTC is used,
 * and this card says so. Saved at once (it is an account setting, not part of the profile form).
 */
const { t } = useI18n()
const auth = useAuthStore()
const toast = useToast()
const saving = ref(false)

const current = computed(() => auth.user?.timeZone ?? '')
const options = computed<SelectOption[]>(() => [
  ...(current.value ? [] : [{ value: '', label: t('profile.timeZone.none') }]),
  ...timeZones().map((z) => ({ value: z, label: z.replace(/_/g, ' ') })),
])

async function choose(value: string): Promise<void> {
  if (!value || value === current.value) return
  saving.value = true
  try {
    await auth.updateMe({ timeZone: value })
    toast.show(t('profile.timeZone.saved'), 'ok')
  } catch {
    toast.show(t('errors.generic'), 'error')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PmCard data-test="profile-time-zone">
    <template #header>
      <h2 class="tz__title">{{ t('profile.timeZone.title') }}</h2>
    </template>
    <PmField :label="t('profile.timeZone.label')" :hint="t('profile.timeZone.hint')">
      <PmSelect
        :model-value="current"
        :options="options"
        :disabled="saving"
        data-test="profile-time-zone-select"
        @update:model-value="choose"
      />
    </PmField>
    <PmNotice v-if="!current" tone="info" class="tz__note" data-test="profile-time-zone-utc">
      {{ t('profile.timeZone.utcFallback') }}
    </PmNotice>
  </PmCard>
</template>

<style scoped>
.tz__title {
  margin: 0;
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.tz__note {
  margin-top: var(--sp-3);
}
</style>
