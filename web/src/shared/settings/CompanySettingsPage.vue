<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  UpdateCompanyRequestDefaultCurrency,
  UpdateCompanyRequestDefaultLocale,
  v1CompanyLogoDestroy,
  v1CompanyLogoUploadsConfirm,
  v1CompanyLogoUploadsShow,
  v1CompanyLogoUploadsStore,
  v1CompanyShow,
  v1CompanyUpdate,
  type CompanyResource,
  type UpdateCompanyRequest,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmCard,
  PmCheckbox,
  PmEmptyState,
  PmField,
  PmImageUpload,
  PmInput,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useImageUpload } from '@/shared/files/useImageUpload'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import PartnerCodeSettings from '@/doors/slate/PartnerCodeSettings.vue'
import ProjectOptionsSettings from '@/doors/slate/ProjectOptionsSettings.vue'
import StorageSettings from './StorageSettings.vue'

/*
 * Company settings (P1-04, D8, P15 = A; prototype Settings → Companies, 4218-4263): the current
 * company's name, default language and currency, and its logo. Owners and admins only: the nav
 * item is hidden from others and the API refuses them anyway.
 */
const { t } = useI18n()
const company = useCompanyStore()
const toast = useToast()
const fields = useFieldErrors()

const LOGO_MAX = 2 * 1024 * 1024
const current = ref<CompanyResource | null>(null)
const saving = ref(false)
const form = reactive({ name: '', defaultLocale: 'en', defaultCurrency: 'EUR' })
const manages = computed(() => company.active?.role === 'owner' || company.active?.role === 'admin')

const locales = computed<SelectOption[]>(() =>
  Object.values(UpdateCompanyRequestDefaultLocale).map((code) => ({
    value: code,
    label: t(`locale.${code}`),
  })),
)
const currencies: SelectOption[] = Object.values(UpdateCompanyRequestDefaultCurrency).map(
  (code) => ({
    value: code,
    label: code,
  }),
)

const upload = useImageUpload(
  {
    request: (body) => v1CompanyLogoUploadsStore(body),
    confirm: (id) => v1CompanyLogoUploadsConfirm(id),
    poll: (id) => v1CompanyLogoUploadsShow(id),
  },
  LOGO_MAX,
)
const uploadError = computed(() =>
  upload.error.value ? t(`upload.errors.${upload.error.value}`, { size: '2 MB' }) : null,
)

async function load(): Promise<void> {
  if (!company.activeId || !manages.value) return
  const response = await v1CompanyShow()
  if (response.status !== 200) return
  current.value = response.data.data
  Object.assign(form, {
    name: current.value.name,
    defaultLocale: current.value.defaultLocale,
    defaultCurrency: current.value.defaultCurrency,
  })
}

onMounted(load)
// P2-01 (found by its e2e): on a direct load or refresh the company list arrives after mount, so
// the role is unknown when the page mounts; load again once it is known (the TD-052 pattern).
watch(() => [company.activeId, manages.value], load)

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  try {
    const response = await v1CompanyUpdate({
      ...form,
      name: form.name.trim(),
    } as UpdateCompanyRequest)
    if (response.status === 200) {
      current.value = response.data.data
      toast.show(t('companySettings.saved'), 'ok')
      void company.load()
    } else if (response.status === 422) {
      fields.set(response.data)
    } else {
      toast.show(t('errors.generic'), 'error')
    }
  } finally {
    saving.value = false
  }
}

// CH-010 P8: calendar subscribe links for the whole company (on by default), saved at once. Off:
// every link stops at once and none can be made; on again, they work again.
const feedsSaving = ref(false)
async function setFeeds(allowed: boolean): Promise<void> {
  feedsSaving.value = true
  try {
    const response = await v1CompanyUpdate({
      calendarFeedsAllowed: allowed,
    } as UpdateCompanyRequest)
    if (response.status === 200) {
      current.value = response.data.data
      toast.show(t('companySettings.saved'), 'ok')
    } else toast.show(t('errors.generic'), 'error')
  } finally {
    feedsSaving.value = false
  }
}

async function chooseLogo(file: File): Promise<void> {
  const image = await upload.upload(file)
  if (image && current.value) {
    current.value = { ...current.value, logo: image }
    void company.load()
  }
}

async function removeLogo(): Promise<void> {
  const response = await v1CompanyLogoDestroy()
  if (response.status === 204 && current.value) {
    current.value = { ...current.value, logo: null }
    upload.reset()
    void company.load()
  }
}
</script>

<template>
  <div class="settings">
    <PmPageHeader :title="t('companySettings.title')" />
    <PmCard v-if="!manages" data-test="settings-forbidden">
      <PmEmptyState :title="t('errors.forbidden')" />
    </PmCard>
    <PmSkeleton v-else-if="!current" />
    <template v-else>
      <PmCard>
        <form class="settings__form" data-test="settings-form" @submit.prevent="save">
          <PmField :label="t('companySettings.name')" :error="fields.error('name')" required>
            <PmInput v-model="form.name" data-test="settings-name" />
          </PmField>
          <PmField :label="t('companySettings.locale')" :error="fields.error('defaultLocale')">
            <PmSelect v-model="form.defaultLocale" :options="locales" data-test="settings-locale" />
          </PmField>
          <PmField :label="t('companySettings.currency')" :error="fields.error('defaultCurrency')">
            <PmSelect
              v-model="form.defaultCurrency"
              :options="currencies"
              data-test="settings-currency"
            />
          </PmField>
          <div class="settings__actions">
            <PmButton type="submit" variant="primary" :loading="saving" data-test="settings-save">{{
              t('companySettings.save')
            }}</PmButton>
          </div>
        </form>
      </PmCard>
      <PmCard>
        <template #header>
          <h2 class="settings__section">{{ t('companySettings.logo') }}</h2>
        </template>
        <PmImageUpload
          shape="tile"
          :name="current.name"
          :src="current.logo?.lg"
          :phase="upload.phase.value"
          :progress="upload.progress.value"
          :error="uploadError"
          :hint="t('logo.hint', { size: '2 MB' })"
          :choose-label="t('logo.upload')"
          :replace-label="t('logo.replace')"
          :remove-label="t('logo.remove')"
          @select="chooseLogo"
          @cancel="upload.cancel"
          @remove="removeLogo"
        />
      </PmCard>
      <!-- P2-01 (C7): the company's own project formats and genres. -->
      <ProjectOptionsSettings />
      <!-- P2-02 half 2 (D7): the company's partner code, for co-productions. -->
      <PartnerCodeSettings v-if="manages" />
      <!-- P2-05 (D-B6, C5): storage used against the quota, and what deleted files will free. -->
      <StorageSettings v-if="manages" />
      <!-- CH-010 P8: calendar subscribe links. -->
      <PmCard data-test="settings-calendar-feeds">
        <template #header>
          <h2 class="settings__section">{{ t('calendar.title') }}</h2>
        </template>
        <PmCheckbox
          :model-value="current.calendarFeedsAllowed"
          :label="t('companySettings.calendarFeeds')"
          :disabled="feedsSaving"
          data-test="settings-calendar-feeds-allowed"
          @update:model-value="setFeeds"
        />
        <p class="settings__hint">{{ t('companySettings.calendarFeedsHint') }}</p>
      </PmCard>
    </template>
  </div>
</template>

<style scoped>
.settings__hint {
  margin: var(--sp-2) 0 0;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.settings {
  display: grid;
  gap: var(--sp-5);
}
.settings__form {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--sp-6);
}
.settings__actions {
  display: flex;
  grid-column: 1 / -1;
  justify-content: flex-end;
}
.settings__section {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
@media (max-width: 760px) {
  .settings__form {
    grid-template-columns: 1fr;
  }
}
</style>
