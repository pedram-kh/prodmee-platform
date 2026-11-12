<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { useCompanyStore } from './companyStore'

const { t } = useI18n()
const company = useCompanyStore()

function onChange(event: Event): void {
  const id = (event.target as HTMLSelectElement).value
  if (id) company.select(id)
}
</script>

<template>
  <label class="switcher">
    <span>{{ t('company.switcher.label') }}</span>
    <select data-test="company-switcher" :value="company.activeId ?? ''" @change="onChange">
      <option v-if="!company.activeId" value="" disabled />
      <option v-for="c in company.companies" :key="c.id" :value="c.id">
        {{ c.name }} · {{ t(`roles.${c.role}`) }}
      </option>
    </select>
  </label>
</template>

<style scoped>
.switcher {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
}
select {
  padding: 0.4rem;
  font: inherit;
  max-width: 100%;
}
</style>
