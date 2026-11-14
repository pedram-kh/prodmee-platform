<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyLeave,
  v1MeDevicesDestroy,
  v1MeDevicesIndex,
  v1MeDevicesSignOutOthers,
  type V1MeDevicesIndex200DataItem,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { useCompanyStore } from '@/shared/company/companyStore'
import { PmBadge, PmButton, PmCard, PmPageHeader, PmTable, useToast } from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { fullDate, relativeTime } from '@/shared/time'

/*
 * Security (P1-07, D6): where you are signed in, and signing any device out, or all the others
 * (TD-015); the companies you belong to, and leaving one (TD-022; P18 = A, so externals can reach
 * it too). A device is described by its browser and system and, behind Prodmee's load balancer,
 * its country; no IP address is kept.
 */
const { t, locale } = useI18n()
const company = useCompanyStore()
const toast = useToast()
const confirm = useConfirm()
const devices = ref<V1MeDevicesIndex200DataItem[]>([])

const place = (code: string | null): string =>
  code
    ? (new Intl.DisplayNames([locale.value], { type: 'region' }).of(code) ?? code)
    : t('security.unknownPlace')

async function load(): Promise<void> {
  const response = await v1MeDevicesIndex()
  if (response.status === 200) devices.value = response.data.data
}
onMounted(() => {
  void load()
  if (!company.loaded) void company.load()
})

async function signOut(id: string): Promise<void> {
  const response = await v1MeDevicesDestroy(id)
  if (response.status === 204) toast.show(t('security.signedOutOne'), 'ok')
  await load()
}

async function signOutOthers(): Promise<void> {
  const ok = await confirm({
    title: t('security.othersTitle'),
    message: t('security.othersText'),
    confirmLabel: t('security.signOutOthers'),
    danger: true,
  })
  if (!ok) return
  const response = await v1MeDevicesSignOutOthers()
  if (response.status === 200) {
    toast.show(t('security.signedOutOthers', { count: response.data.data.signedOut }), 'ok')
  }
  await load()
}

async function leave(id: string, name: string): Promise<void> {
  const ok = await confirm({
    title: t('security.leaveTitle', { name }),
    message: t('security.leaveText', { name }),
    confirmLabel: t('security.leave'),
    danger: true,
  })
  if (!ok) return
  const response = await v1CompanyLeave({ headers: { 'X-Company': id } })
  if (response.status === 204) {
    toast.show(t('security.left', { name }), 'ok')
    if (company.activeId === id) company.reset()
    await company.load()
    return
  }
  toast.show(
    errorCode(response.data) === 'last_owner' ? t('security.lastOwner') : t('errors.generic'),
    'error',
  )
}
</script>

<template>
  <div class="security">
    <PmPageHeader :title="t('security.title')" />
    <PmCard :padded="false">
      <PmTable
        :columns="[
          { key: 'device', label: t('security.device') },
          { key: 'place', label: t('security.place') },
          { key: 'signedIn', label: t('security.signedIn') },
          { key: 'lastUsed', label: t('security.lastUsed') },
          { key: 'actions', label: t('security.actions') },
        ]"
        :rows="
          devices.map((d) => ({
            id: d.id,
            device: d.deviceLabel ?? t('security.unknownDevice'),
            current: d.current,
            place: place(d.countryCode),
            signedIn: fullDate(d.signedInAt, locale),
            lastUsed: d.lastUsedAt ? relativeTime(d.lastUsedAt, locale) : '—',
          }))
        "
        :row-key="(r) => String(r.id)"
        :row-test="(r) => (r.current ? 'device-current' : 'device-other')"
        :caption="t('security.devices')"
        caption-visible
        data-test="devices"
      >
        <template #cell-device="{ row }">
          {{ row.device }}
          <PmBadge v-if="row.current" tone="ok">{{ t('security.thisDevice') }}</PmBadge>
        </template>
        <template #cell-actions="{ row }">
          <PmButton
            v-if="!row.current"
            size="sm"
            data-test="device-sign-out"
            @click="signOut(String(row.id))"
            >{{ t('security.signOut') }}</PmButton
          >
        </template>
      </PmTable>
    </PmCard>
    <PmButton
      v-if="devices.length > 1"
      variant="danger"
      data-test="devices-sign-out-others"
      @click="signOutOthers"
      >{{ t('security.signOutOthers') }}</PmButton
    >

    <PmCard :padded="false">
      <PmTable
        :columns="[
          { key: 'name', label: t('security.company') },
          { key: 'role', label: t('security.role') },
          { key: 'actions', label: t('security.actions') },
        ]"
        :rows="
          company.companies.map((c) => ({ id: c.id, name: c.name, role: t(`roles.${c.role}`) }))
        "
        :row-key="(r) => String(r.id)"
        :caption="t('security.companies')"
        caption-visible
        data-test="my-companies"
      >
        <template #cell-actions="{ row }">
          <PmButton
            size="sm"
            variant="ghost"
            :data-test="`leave-${row.name}`"
            @click="leave(String(row.id), String(row.name))"
            >{{ t('security.leave') }}</PmButton
          >
        </template>
        <template #empty>
          <p class="security__empty">{{ t('security.noCompanies') }}</p>
        </template>
      </PmTable>
    </PmCard>
  </div>
</template>

<style scoped>
.security {
  display: grid;
  gap: var(--sp-5);
}
.security__empty {
  padding: var(--sp-4) var(--sp-5);
  color: var(--text3);
}
</style>
