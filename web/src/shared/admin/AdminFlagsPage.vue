<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1AdminFlagsIndex,
  v1AdminFlagsUpdate,
  type V1AdminFlagsIndex200DataItem,
} from '@/api/generated/prodmee'
import { PmCard, PmCheckbox, useToast } from '@/shared/design-system'
import AdminGate from './AdminGate.vue'
import { useAdminStore } from './adminStore'

/*
 * Feature flags (P1-07, D4): a global flag is switched here (a fresh code, P3) and read back; a
 * company flag is switched on the company's page, and this page lists the companies that have
 * their own value. `feature:set` stays for operators.
 */
const { t } = useI18n()
const admin = useAdminStore()
const toast = useToast()
const flags = ref<V1AdminFlagsIndex200DataItem[]>([])

async function load(): Promise<void> {
  const response = await v1AdminFlagsIndex()
  if (response.status === 200) flags.value = response.data.data
}
onMounted(load)

async function switchGlobal(flag: string, value: boolean): Promise<void> {
  const response = await admin.act(() => v1AdminFlagsUpdate(flag, { value }))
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
      <PmCheckbox
        v-if="f.scope === 'global'"
        :model-value="f.globalValue === true"
        :label="t('admin.flags.on')"
        :data-test="`admin-flag-toggle-${f.flag}`"
        @update:model-value="(v: boolean) => switchGlobal(f.flag, v)"
      />
      <template v-else>
        <p v-if="f.overrides.length === 0">{{ t('admin.flags.noOverrides') }}</p>
        <ul v-else class="admin-flag__overrides">
          <li v-for="o in f.overrides" :key="o.companyId">
            <RouterLink :to="`/admin/companies/${o.companyId}`">{{
              o.companyName ?? o.companyId
            }}</RouterLink>
            · {{ o.value ? t('activity.on') : t('activity.off') }}
          </li>
        </ul>
      </template>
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
.admin-flag__overrides {
  margin: 0;
  padding-left: var(--sp-5);
}
</style>
