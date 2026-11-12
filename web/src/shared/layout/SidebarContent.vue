<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import logo from '@/assets/prodmee-mark.png'
import CompanySwitcher from '@/shared/company/CompanySwitcher.vue'
import { useCompanyStore } from '@/shared/company/companyStore'
import DoorSwitcher from './DoorSwitcher.vue'
import NavMenu from './NavMenu.vue'
import UserMenu from './UserMenu.vue'
import { useDoors } from './useDoors'

// Sidebar contents (prototype lines 27-74): logo, company, user, nav, doors, footer.
const { t } = useI18n()
const company = useCompanyStore()
const doors = useDoors()
</script>

<template>
  <div class="sb">
    <div class="sb__head">
      <img :src="logo" :alt="t('shell.logo')" class="sb__logo" />
    </div>
    <CompanySwitcher v-if="company.companies.length > 0" />
    <UserMenu />
    <NavMenu />
    <span class="sb__fill" />
    <DoorSwitcher :doors="doors" current="slate" />
    <footer class="sb__bottom">
      <RouterLink to="/status" class="sb__status mono">{{ t('shell.footer.status') }}</RouterLink>
    </footer>
  </div>
</template>

<style scoped>
.sb {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 0;
  overflow-y: auto;
}
.sb__head {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
  height: var(--sb-head-h);
  padding: 0 var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
}
.sb__logo {
  display: block;
  max-width: 70%;
  height: var(--sp-8);
  object-fit: contain;
}
.sb__fill {
  flex: 1;
}
.sb__bottom {
  padding: var(--sp-4) var(--sp-5);
  border-top: var(--hairline) solid var(--border);
  text-align: center;
}
.sb__status {
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
</style>
