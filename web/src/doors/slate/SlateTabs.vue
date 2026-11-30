<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { useCompanyStore } from '@/shared/company/companyStore'
import { useEdgeFade } from '@/shared/design-system/edgeFade'

/*
 * The Slate page's tabs (CH-007 F4, Pedram 2026-11-30): Board | List | Greenlight at the top of
 * each of the three pages. They are links, not panels: each tab keeps its own address (/slate,
 * /projects, /greenlight), so a link, a reload and Back work as before. The underline look of
 * PmTabs (DESIGN-SYSTEM §6); the current one carries aria-current="page".
 *
 * Who sees which (unchanged from the old menu items): Board and Greenlight for owners, admins and
 * members (never an external, P2-01 P7 = A, P3 P9 = A); List for everyone with the Slate door. The
 * Greenlight page's own gate stays the API's (GreenlightListController).
 */
const { t } = useI18n()
const route = useRoute()
const company = useCompanyStore()
const internal = computed(() => company.active !== null && company.active.role !== 'external')

const tabs = computed(() =>
  [
    { key: 'board', to: '/slate', label: t('slate.tabs.board'), show: internal.value },
    { key: 'list', to: '/projects', label: t('slate.tabs.list'), show: true },
    {
      key: 'greenlight',
      to: '/greenlight',
      label: t('slate.tabs.greenlight'),
      show: internal.value,
    },
  ].filter((tab) => tab.show),
)
const current = computed(() => {
  if (route.path.startsWith('/greenlight')) return 'greenlight'
  if (route.path.startsWith('/projects')) return 'list'
  return 'board'
})
const row = ref<HTMLElement | null>(null)
const fade = useEdgeFade(() => row.value)
</script>

<template>
  <nav class="slate-tabs" :aria-label="t('slate.tabs.label')" data-test="slate-tabs">
    <ul ref="row" class="slate-tabs__list" :class="fade.classes.value" :data-cut="fade.cut.value">
      <li v-for="tab in tabs" :key="tab.key">
        <RouterLink
          :to="tab.to"
          class="slate-tabs__tab"
          :class="{ 'slate-tabs__tab--current': current === tab.key }"
          active-class=""
          exact-active-class=""
          :aria-current="current === tab.key ? 'page' : undefined"
          :data-test="`slate-tab-${tab.key}`"
        >
          {{ tab.label }}
        </RouterLink>
      </li>
    </ul>
  </nav>
</template>

<style scoped>
.slate-tabs {
  min-width: 0;
  margin-bottom: var(--sp-6);
}
.slate-tabs__list {
  display: flex;
  min-width: 0;
  max-width: 100%;
  margin: 0;
  padding: 0;
  gap: var(--sp-6);
  overflow-x: auto;
  overflow-y: hidden;
  border-bottom: var(--hairline) solid var(--border);
  list-style: none;
}
.slate-tabs__tab {
  display: inline-flex;
  flex: none;
  white-space: nowrap;
  align-items: center;
  margin-bottom: calc(var(--hairline) * -1);
  padding: var(--sp-3) 0;
  border-bottom: var(--bw-top-accent) solid transparent;
  color: var(--text2);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-decoration: none;
}
.slate-tabs__tab:hover {
  color: var(--text);
}
.slate-tabs__tab:focus-visible {
  border-radius: var(--r-sm);
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
.slate-tabs__tab--current {
  border-bottom-color: var(--red);
  color: var(--text);
}
</style>
