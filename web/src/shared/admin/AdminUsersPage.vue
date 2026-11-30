<script setup lang="ts">
import { bothNames } from './format'
import type { StatusKey } from '@/shared/design-system'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1AdminUsersIndex, type V1AdminUsersIndex200DataItem } from '@/api/generated/prodmee'
import { PmBadge, PmButton, PmCard, PmField, PmInput, PmTable } from '@/shared/design-system'
import { fullDate } from '@/shared/time'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * The console's accounts (P1-07, D4; the prototype's Settings → Users, 4113-4169): find an account
 * by name or email and open it. No role, company or delete controls: owners manage their own
 * members, and erasure is TD-042.
 */
const admin = useAdminStore()
const { t, locale } = useI18n()
const users = ref<V1AdminUsersIndex200DataItem[]>([])
const cursor = ref<string | null>(null)
const search = ref('')

async function load(more = false): Promise<void> {
  const response = await admin.read(() =>
    v1AdminUsersIndex({
      limit: 50,
      ...(search.value.trim() ? { query: search.value.trim() } : {}),
      ...(more && cursor.value ? { cursor: cursor.value } : {}),
    }),
  )
  if (response.status !== 200) return
  users.value = more ? [...users.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())
</script>

<template>
  <AdminGate :title="t('admin.users.title')">
    <PmCard>
      <form class="admin-search" role="search" @submit.prevent="load()">
        <PmField :label="t('admin.search')">
          <PmInput v-model="search" type="search" data-test="admin-users-search" />
        </PmField>
        <PmButton type="submit">{{ t('admin.searchButton') }}</PmButton>
      </form>
    </PmCard>
    <PmTable
      :columns="[
        { key: 'name', label: t('admin.users.name') },
        { key: 'email', label: t('admin.users.email') },
        { key: 'status', label: t('admin.status') },
        { key: 'companies', label: t('admin.users.companies') },
        { key: 'created', label: t('admin.created') },
      ]"
      :rows="
        users.map((u) => ({
          id: u.id,
          name: bothNames(u.name, u.displayName, t),
          email: u.email,
          status: u.status,
          admin: u.platformAdmin,
          companies: String(u.companies),
          created: fullDate(u.createdAt, locale),
        }))
      "
      :row-key="(r) => String(r.id)"
      :row-test="(r) => `admin-user-${r.email}`"
      :caption="t('admin.users.title')"
      :empty="t('admin.users.empty')"
      data-test="admin-users"
    >
      <template #cell-name="{ row }">
        <RouterLink :to="`/admin/users/${row.id}`" data-test="admin-user-open">{{
          row.name
        }}</RouterLink>
        <PmBadge v-if="row.admin" tone="info">{{ t('admin.users.platformAdmin') }}</PmBadge>
      </template>
      <template #cell-status="{ row }">
        <PmBadge :status="`user.${row.status}` as StatusKey" />
      </template>
    </PmTable>
    <PmButton v-if="cursor" @click="load(true)">{{ t('activity.loadMore') }}</PmButton>
  </AdminGate>
</template>

<style scoped>
.admin-search {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--sp-3);
}
</style>
