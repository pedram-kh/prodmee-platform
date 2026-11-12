<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmField, PmSelect, type SelectOption } from '@/shared/design-system'
import { useCompanyStore } from './companyStore'

// The active company (prototype .sb-coswitch, line 383), in the sidebar (P1 = A).
const { t } = useI18n()
const company = useCompanyStore()

const options = computed<SelectOption[]>(() => [
  ...(company.activeId ? [] : [{ value: '', label: '—', disabled: true }]),
  ...company.companies.map((c) => ({ value: c.id, label: `${c.name} · ${t(`roles.${c.role}`)}` })),
])
const value = computed({
  get: () => company.activeId ?? '',
  set: (id: string) => {
    if (id) company.select(id)
  },
})
</script>

<template>
  <div class="switcher">
    <PmField :label="t('company.switcher.label')">
      <PmSelect v-model="value" :options="options" size="sm" data-test="company-switcher" />
    </PmField>
  </div>
</template>

<style scoped>
.switcher {
  padding: var(--sp-4) var(--sp-5) var(--sp-2);
}
</style>
