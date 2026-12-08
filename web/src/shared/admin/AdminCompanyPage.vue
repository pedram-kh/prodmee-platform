<script setup lang="ts">
import type { StatusKey } from '@/shared/design-system'
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1AdminCompaniesReactivate,
  v1AdminCompaniesShow,
  v1AdminCompaniesStorageQuota,
  v1AdminCompaniesSuspend,
  v1AdminFlagsUpdate,
  type V1AdminCompaniesShow200Data,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmField,
  PmInput,
  PmSwitch,
  PmTable,
  useToast,
} from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { fullDate } from '@/shared/time'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'
import { MODEL_LABELS, count, money, bothNames } from './format'

/*
 * One company in the console (P1-07, D3, D4): about it, never into it. Its owners and member count,
 * this month's Sícala usage by model, its own flag values, and suspend or reactivate (a fresh code,
 * P3; its members are refused at their next request and its owners are told, P9).
 */
const { t, locale } = useI18n()
const route = useRoute()
const admin = useAdminStore()
const toast = useToast()
const confirm = useConfirm()
const company = ref<V1AdminCompaniesShow200Data | null>(null)
const busy = ref(false)

async function load(): Promise<void> {
  const response = await admin.read(() => v1AdminCompaniesShow(String(route.params.companyId)))
  company.value = response.status === 200 ? response.data.data : null
  const own = company.value?.storage.quotaBytes
  quotaGb.value = own === null || own === undefined ? '' : String(Math.round(own / GB))
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

async function setSuspended(suspend: boolean): Promise<void> {
  if (!company.value) return
  const ok = await confirm({
    title: suspend ? t('admin.company.suspendTitle') : t('admin.company.reactivateTitle'),
    message: suspend
      ? t('admin.company.suspendText', { name: company.value.name })
      : t('admin.company.reactivateText', { name: company.value.name }),
    confirmLabel: suspend ? t('admin.company.suspend') : t('admin.company.reactivate'),
    danger: suspend,
  })
  if (!ok) return
  busy.value = true
  const id = company.value.id
  const response = await admin.act(() =>
    suspend ? v1AdminCompaniesSuspend(id) : v1AdminCompaniesReactivate(id),
  )
  busy.value = false
  if (response.status === 200) {
    company.value = { ...company.value, ...response.data.data }
    toast.show(suspend ? t('admin.company.suspended') : t('admin.company.reactivated'), 'ok')
  }
}

// P2-05 (D-B6, PQ2 = A): the company's storage quota in GB; empty is the platform default.
const quotaGb = ref('')
const savingQuota = ref(false)
const GB = 1024 * 1024 * 1024

async function saveQuota(): Promise<void> {
  if (!company.value) return
  const text = quotaGb.value.trim()
  const gigabytes = text === '' ? null : Number(text)
  if (gigabytes !== null && (!Number.isInteger(gigabytes) || gigabytes < 1)) {
    toast.show(t('admin.company.quotaInvalid'), 'error')
    return
  }
  savingQuota.value = true
  const id = company.value.id
  const response = await admin.act(() => v1AdminCompaniesStorageQuota(id, { gigabytes }))
  savingQuota.value = false
  if (response.status === 200) {
    company.value = { ...company.value, storage: response.data.data }
    toast.show(t('admin.company.quotaSaved'), 'ok')
  }
}

const switching = ref<string | null>(null)

async function switchFlag(flag: string, value: boolean): Promise<void> {
  if (!company.value) return
  const id = company.value.id
  switching.value = flag
  const response = await admin.act(() => v1AdminFlagsUpdate(flag, { value, companyId: id }))
  switching.value = null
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
  <AdminGate :title="company?.name ?? t('admin.companies.title')">
    <template v-if="company">
      <PmCard>
        <dl class="admin-facts" data-test="admin-company-facts">
          <div>
            <dt>{{ t('admin.status') }}</dt>
            <dd>
              <PmBadge
                :status="`company.${company.status}` as StatusKey"
                data-test="admin-company-status"
              />
            </dd>
          </div>
          <div>
            <dt>{{ t('admin.companies.slug') }}</dt>
            <dd>{{ company.slug }}</dd>
          </div>
          <div>
            <dt>{{ t('admin.companies.members') }}</dt>
            <dd>{{ company.members }}</dd>
          </div>
          <div>
            <dt>{{ t('admin.created') }}</dt>
            <dd>{{ fullDate(company.createdAt, locale) }}</dd>
          </div>
          <div>
            <dt>{{ t('admin.companies.owners') }}</dt>
            <dd>
              <span v-for="o in company.owners" :key="o.id" class="admin-owner"
                >{{ bothNames(o.name, o.displayName, t) }} · {{ o.email }}</span
              >
            </dd>
          </div>
        </dl>
        <PmButton
          v-if="company.status === 'active'"
          variant="danger"
          :loading="busy"
          data-test="admin-company-suspend"
          @click="setSuspended(true)"
          >{{ t('admin.company.suspend') }}</PmButton
        >
        <PmButton
          v-else
          variant="primary"
          :loading="busy"
          data-test="admin-company-reactivate"
          @click="setSuspended(false)"
          >{{ t('admin.company.reactivate') }}</PmButton
        >
      </PmCard>

      <PmTable
        :columns="[
          { key: 'model', label: t('admin.usage.model') },
          { key: 'calls', label: t('admin.usage.calls') },
          { key: 'cost', label: t('admin.usage.cost') },
        ]"
        :rows="
          company.usage.byModel.map((m) => ({
            id: m.model,
            model: MODEL_LABELS[m.model] ?? m.model,
            calls: count(m.calls, locale),
            cost: money(m.costMicros, locale),
          }))
        "
        :row-key="(r) => String(r.id)"
        :caption="t('admin.company.usage', { month: company.usage.month })"
        :empty="t('admin.usage.empty')"
        caption-visible
      >
      </PmTable>

      <PmCard data-test="admin-company-storage">
        <h2 class="admin-subtitle">{{ t('admin.company.storage') }}</h2>
        <p class="admin-hint">
          {{ t('admin.company.quotaHint', { gb: Math.round(company.storage.defaultBytes / GB) }) }}
        </p>
        <form class="admin-quota" @submit.prevent="saveQuota">
          <PmField :label="t('admin.company.quota')">
            <PmInput
              v-model="quotaGb"
              inputmode="numeric"
              :placeholder="String(Math.round(company.storage.defaultBytes / GB))"
              data-test="admin-company-quota"
            />
          </PmField>
          <PmButton type="submit" :loading="savingQuota" data-test="admin-company-quota-save">{{
            t('admin.company.quotaSave')
          }}</PmButton>
        </form>
      </PmCard>

      <PmCard>
        <h2 class="admin-subtitle">{{ t('admin.nav.flags') }}</h2>
        <template v-for="f in company.flags" :key="f.flag">
          <PmSwitch
            :model-value="f.value"
            :busy="switching === f.flag"
            :label="t(`admin.flags.names.${f.flag}`, f.flag)"
            :data-test="`admin-company-flag-${f.flag}`"
            @update:model-value="(v: boolean) => switchFlag(f.flag, v)"
          />
          <!-- CH-012: a flag of the whole platform this company can be kept out of. -->
          <p
            v-if="f.scope === 'global_company'"
            class="admin-flag-hint"
            :data-test="`admin-company-flag-hint-${f.flag}`"
          >
            {{ t('admin.flags.companyHint') }}
          </p>
        </template>
      </PmCard>
    </template>
  </AdminGate>
</template>

<style scoped>
.admin-flag-hint {
  margin: var(--sp-1) 0 var(--sp-3);
  color: var(--text3);
  font-size: var(--fs-sm);
}
.admin-facts {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr));
  gap: var(--sp-4);
  margin: 0 0 var(--sp-5);
}
.admin-facts dt {
  color: var(--text3);
  font-size: var(--fs-sm);
}
.admin-facts dd {
  margin: 0;
}
.admin-owner {
  display: block;
}
.admin-hint {
  margin: 0 0 var(--sp-4);
  color: var(--text3);
  font-size: var(--fs-sm);
}
.admin-quota {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-3);
}
.admin-subtitle {
  margin: 0 0 var(--sp-4);
  font-size: var(--fs-lg);
}
</style>
