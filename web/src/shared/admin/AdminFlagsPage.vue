<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1AdminFlagsIndex,
  v1AdminFlagsUpdate,
  type V1AdminFlagsIndex200DataItem,
} from '@/api/generated/prodmee'
import { PmCard, PmSwitch, useToast } from '@/shared/design-system'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * Feature flags (P1-07, D4): a global flag is switched here, and a company flag for each company,
 * here or on the company's page (walk F7: both show the same value, read from the server). Every
 * switch asks for a fresh code (P3) and shows the value read back. `feature:set` stays for
 * operators. CH-012: a `global_company` flag (content.enabled) has both: the whole platform, and each
 * company, which off is kept out and on follows the whole platform.
 */
const { t } = useI18n()
const admin = useAdminStore()
const toast = useToast()
const flags = ref<V1AdminFlagsIndex200DataItem[]>([])

async function load(): Promise<void> {
  const response = await admin.read(() => v1AdminFlagsIndex())
  if (response.status === 200) flags.value = response.data.data
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

const busy = ref<string | null>(null)

async function switchFlag(flag: string, value: boolean, companyId?: string): Promise<void> {
  busy.value = `${flag}:${companyId ?? ''}`
  const response = await admin.act(() =>
    v1AdminFlagsUpdate(flag, companyId ? { value, companyId } : { value }),
  )
  busy.value = null
  if (response.status === 200) {
    toast.show(
      t('admin.flags.readBack', {
        flag,
        state: response.data.data.to ? t('activity.on') : t('activity.off'),
      }),
      'ok',
    )
  }
  await load()
}
</script>

<template>
  <AdminGate :title="t('admin.flags.title')">
    <PmCard v-for="f in flags" :key="f.flag" :data-test="`admin-flag-${f.flag}`">
      <h2 class="admin-flag__name">
        {{ t(`admin.flags.names.${f.flag}`, f.flag) }} <code>{{ f.flag }}</code>
      </h2>
      <p class="admin-flag__scope">{{ t(`admin.flags.scope.${f.scope}`) }}</p>
      <PmSwitch
        v-if="f.scope !== 'company'"
        :model-value="f.globalValue === true"
        :label="t('admin.flags.everywhere')"
        :busy="busy === `${f.flag}:`"
        :data-test="`admin-flag-toggle-${f.flag}`"
        @update:model-value="(v: boolean) => switchFlag(f.flag, v)"
      />
      <p v-if="f.scope === 'global_company'" class="admin-flag__hint">
        {{ t('admin.flags.companyHint') }}
      </p>
      <ul
        v-if="f.scope !== 'global'"
        class="admin-flag__companies"
        :data-test="`admin-flag-companies-${f.flag}`"
      >
        <li v-for="c in f.companies" :key="c.companyId">
          <PmSwitch
            :model-value="c.value"
            :label="c.companyName"
            :busy="busy === `${f.flag}:${c.companyId}`"
            :data-test="`admin-flag-toggle-${f.flag}-${c.companyId}`"
            @update:model-value="(v: boolean) => switchFlag(f.flag, v, c.companyId)"
          />
          <RouterLink :to="`/admin/companies/${c.companyId}`" class="admin-flag__open">{{
            t('admin.flags.openCompany')
          }}</RouterLink>
        </li>
        <li v-if="f.companies.length === 0">{{ t('admin.companies.empty') }}</li>
      </ul>
    </PmCard>
  </AdminGate>
</template>

<style scoped>
.admin-flag__name {
  margin: 0;
  font-size: var(--fs-lg);
}
.admin-flag__scope {
  margin: var(--sp-1) 0 var(--sp-4);
  color: var(--text3);
}
.admin-flag__hint {
  margin: var(--sp-4) 0 var(--sp-3);
  color: var(--text3);
  font-size: var(--fs-sm);
}
.admin-flag__companies {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.admin-flag__companies li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.admin-flag__open {
  color: var(--text2);
  font-size: var(--fs-sm);
}
</style>
