<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import logo from '@/assets/prodmee-mark.png'
import CompanySwitcher from '@/shared/company/CompanySwitcher.vue'
import { useCompanyStore } from '@/shared/company/companyStore'
import DoorSwitcher from './DoorSwitcher.vue'
import NavMenu from './NavMenu.vue'
import UserMenu from './UserMenu.vue'
import { useCurrentDoor, useDoors } from './useDoors'

// Sidebar contents (prototype lines 27-74): logo, company, user, nav, doors, footer.
// The head (P1-07, P14 = A; prototype 1534-1538): with a company, its logo (or its name); with
// none, Prodmee's own logo. "Powered by Prodmee" sits at the bottom left, directly above
// "System status" (P1-07 walk F1, Pedram), in the sidebar and the phone drawer alike.
const { t } = useI18n()
const company = useCompanyStore()
const doors = useDoors()
// P4: in the Content door (the writer's) the head is Prodmee's own logo: no company cobrand, no
// company switcher, no "Powered by" (prototype renderWriterSidebar, N5082–5104).
const door = useCurrentDoor()
const cobrand = () => door.value === 'slate' && company.active !== null
// The door you are in always counts (Become a writer is in the Content door before the persona).
const shown = () => [...new Set([...doors.value, door.value])]
</script>

<template>
  <div class="sb">
    <div class="sb__head" :class="{ 'sb__head--co': cobrand() }">
      <div v-if="cobrand() && company.active" class="sb__cobrand" data-test="sidebar-cobrand">
        <img
          v-if="company.active.logo"
          :src="company.active.logo.sm"
          :alt="company.active.name"
          class="sb__colog"
        />
        <span v-else class="sb__coname">{{ company.active.name }}</span>
      </div>
      <img v-else :src="logo" :alt="t('shell.logo')" class="sb__logo" />
    </div>
    <CompanySwitcher v-if="door === 'slate' && company.companies.length > 0" />
    <UserMenu />
    <NavMenu />
    <span class="sb__fill" />
    <DoorSwitcher :doors="shown()" :current="door" />
    <footer class="sb__bottom">
      <span v-if="cobrand()" class="sb__powered mono" data-test="powered-by"
        >{{ t('shell.poweredBy') }} <img :src="logo" :alt="t('shell.logo')" class="sb__pwr-mark"
      /></span>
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
.sb__head--co {
  height: auto;
  min-height: var(--sb-head-h);
}
.sb__cobrand {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--sp-2);
  width: 100%;
  padding: var(--sp-5) 0 var(--sp-4);
}
.sb__colog {
  display: block;
  max-width: 100%;
  max-height: 4.5rem;
  object-fit: contain;
}
.sb__coname {
  width: 100%;
  color: var(--text);
  font-size: var(--fs-xl);
  font-weight: var(--fw-bold);
  line-height: var(--lh-tight);
  text-align: center;
}
.sb__powered {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  /* Readable at its small size (WCAG AA): the secondary text colour, full opacity. */
  color: var(--text2);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
  white-space: nowrap;
}
.sb__pwr-mark {
  height: 0.75rem;
}
.sb__fill {
  flex: 1;
}
.sb__bottom {
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  padding: var(--sp-4) var(--sp-5);
  border-top: var(--hairline) solid var(--border);
  text-align: center;
}
.sb__bottom .sb__powered {
  align-self: flex-start;
}
.sb__status {
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
</style>
