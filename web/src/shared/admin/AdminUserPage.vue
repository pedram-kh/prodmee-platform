<script setup lang="ts">
import { bothNames } from './format'
import type { StatusKey } from '@/shared/design-system'
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1AdminUsersDisable,
  v1AdminUsersEnable,
  v1AdminUsersShow,
  type V1AdminUsersShow200Data,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmBadge, PmButton, PmCard, PmNotice, PmTable, useToast } from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * One account in the console (P1-07, D4): its companies, owned first, so the admin sees what
 * disabling it affects; disable (signed out everywhere at once) or enable, with a fresh code (P3).
 * Refused: your own account, the last platform admin, the last owner of a company (TD-021). The
 * companies that block disabling (this account is their last active owner) are marked in the
 * table (walk F4). The "Membership" column is the membership's own status, kept while the account
 * is disabled (walk F5).
 */
const { t } = useI18n()
const route = useRoute()
const admin = useAdminStore()
const toast = useToast()
const confirm = useConfirm()
const user = ref<V1AdminUsersShow200Data | null>(null)
const busy = ref(false)
const refusal = ref<string | null>(null)

async function load(): Promise<void> {
  const response = await admin.read(() => v1AdminUsersShow(String(route.params.userId)))
  user.value = response.status === 200 ? response.data.data : null
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

async function setDisabled(disable: boolean): Promise<void> {
  if (!user.value) return
  const ok = await confirm({
    title: disable ? t('admin.user.disableTitle') : t('admin.user.enableTitle'),
    message: disable
      ? t('admin.user.disableText', { name: user.value.name })
      : t('admin.user.enableText', { name: user.value.name }),
    confirmLabel: disable ? t('admin.user.disable') : t('admin.user.enable'),
    danger: disable,
  })
  if (!ok) return
  busy.value = true
  refusal.value = null
  const id = user.value.id
  const response = await admin.act(() =>
    disable ? v1AdminUsersDisable(id) : v1AdminUsersEnable(id),
  )
  busy.value = false
  if (response.status === 200 && 'data' in response.data) {
    user.value = response.data.data
    toast.show(disable ? t('admin.user.disabled') : t('admin.user.enabled'), 'ok')
    return
  }
  refusal.value = errorCode(response.data)
}
</script>

<template>
  <AdminGate :title="user ? bothNames(user.name, user.displayName, t) : t('admin.users.title')">
    <template v-if="user">
      <PmCard>
        <p class="admin-line">
          {{ user.email }}
          <PmBadge :status="`user.${user.status}` as StatusKey" data-test="admin-user-status" />
          <PmBadge v-if="user.platformAdmin" tone="info">{{
            t('admin.users.platformAdmin')
          }}</PmBadge>
        </p>
        <p
          v-if="user.status === 'disabled' && user.memberships.length > 0"
          class="admin-note"
          data-test="admin-user-disabled-note"
        >
          {{ t('admin.user.disabledNote') }}
        </p>
        <PmNotice v-if="refusal" tone="error" data-test="admin-user-refusal">{{
          t(`admin.user.refused.${refusal}`, t('errors.generic'))
        }}</PmNotice>
        <PmButton
          v-if="user.status !== 'disabled'"
          variant="danger"
          :loading="busy"
          data-test="admin-user-disable"
          @click="setDisabled(true)"
          >{{ t('admin.user.disable') }}</PmButton
        >
        <PmButton
          v-else
          variant="primary"
          :loading="busy"
          data-test="admin-user-enable"
          @click="setDisabled(false)"
          >{{ t('admin.user.enable') }}</PmButton
        >
      </PmCard>
      <PmTable
        :columns="[
          { key: 'name', label: t('admin.companies.name') },
          { key: 'role', label: t('admin.user.role') },
          { key: 'status', label: t('admin.user.membership') },
        ]"
        :rows="
          user.memberships.map((m) => ({
            id: m.companyId,
            name: m.name,
            role: t(`roles.${m.role}`),
            status:
              m.companyStatus === 'suspended'
                ? t('admin.companyStatus.suspended')
                : t(`admin.membershipStatus.${m.status}`),
            lastOwner: m.lastOwner,
          }))
        "
        :row-key="(r) => String(r.id)"
        :caption="t('admin.user.companies')"
        :empty="t('admin.user.noCompanies')"
        caption-visible
        data-test="admin-user-companies"
      >
        <template #cell-name="{ row }">
          <RouterLink :to="`/admin/companies/${row.id}`">{{ row.name }}</RouterLink>
        </template>
        <template #cell-role="{ row }">
          {{ row.role }}
          <PmBadge
            v-if="row.lastOwner"
            tone="warn"
            :data-test="`admin-user-last-owner-${row.id}`"
            >{{ t('admin.user.lastOwner') }}</PmBadge
          >
        </template>
      </PmTable>
    </template>
  </AdminGate>
</template>

<style scoped>
.admin-note {
  margin: 0 0 var(--sp-4);
  color: var(--text2);
}
.admin-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  margin: 0 0 var(--sp-4);
}
</style>
