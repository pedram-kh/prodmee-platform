<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmField, PmSelect, type SelectOption } from '@/shared/design-system'
import { useCompanyStore } from './companyStore'

// The active company (prototype .sb-coswitch, line 383), in the sidebar (P1 = A).
const { t } = useI18n()
const company = useCompanyStore()

const options = computed<SelectOption[]>(() => [
  // TD-025 (P1-04): with several companies and none chosen yet, say what to do.
  ...(company.activeId ? [] : [{ value: '', label: t('company.choose'), disabled: true }]),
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
      <div class="switcher__row">
        <!-- The active company's logo, beside its name (P1-04, P11 = A). Decorative. -->
        <img
          v-if="company.active?.logo"
          :src="company.active.logo.sm"
          alt=""
          class="switcher__logo"
          data-test="company-logo"
        />
        <PmSelect v-model="value" :options="options" size="sm" data-test="company-switcher" />
      </div>
    </PmField>
  </div>
</template>

<style scoped>
.switcher {
  padding: var(--sp-4) var(--sp-5) var(--sp-2);
}
.switcher__row {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
}
.switcher__row > :last-child {
  flex: 1;
  min-width: 0;
}
.switcher__logo {
  flex: none;
  width: var(--logo-mark);
  height: var(--logo-mark);
  border-radius: var(--r-sm);
  background: var(--bg);
  object-fit: contain;
}
</style>
