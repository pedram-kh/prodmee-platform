<script setup lang="ts">
import { bothNames } from './format'
import type { StatusKey } from '@/shared/design-system'
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1AdminCompaniesIndex,
  v1AdminCompaniesStore,
  type V1AdminCompaniesIndex200DataItem,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmField,
  PmInput,
  PmSelect,
  PmTable,
  useToast,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { fullDate } from '@/shared/time'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * The console's companies (P1-07, D4; the prototype's Settings → Companies, 4218-4255): find a
 * company, open it, or create one with its first owner (a new owner gets an invited account and
 * the "added to a company" email, P11 = A).
 */
const { t, locale } = useI18n()
const admin = useAdminStore()
const toast = useToast()
const fields = useFieldErrors()
const companies = ref<V1AdminCompaniesIndex200DataItem[]>([])
const cursor = ref<string | null>(null)
const search = ref('')
const form = reactive({ name: '', ownerEmail: '', ownerName: '', locale: 'en' })
const creating = ref(false)

async function load(more = false): Promise<void> {
  const response = await admin.read(() =>
    v1AdminCompaniesIndex({
      limit: 50,
      ...(search.value.trim() ? { query: search.value.trim() } : {}),
      ...(more && cursor.value ? { cursor: cursor.value } : {}),
    }),
  )
  if (response.status !== 200) return
  companies.value = more ? [...companies.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor
}

// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

async function create(): Promise<void> {
  creating.value = true
  fields.clear()
  const response = await admin.act(() =>
    v1AdminCompaniesStore({
      name: form.name,
      ownerEmail: form.ownerEmail,
      ...(form.ownerName.trim() ? { ownerName: form.ownerName } : {}),
      locale: form.locale as 'en' | 'es',
    }),
  )
  creating.value = false
  if (response.status === 201) {
    toast.show(t('admin.companies.created', { name: response.data.data.name }), 'ok')
    Object.assign(form, { name: '', ownerEmail: '', ownerName: '', locale: 'en' })
    await load()
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <AdminGate :title="t('admin.companies.title')">
    <PmCard>
      <form class="admin-search" role="search" @submit.prevent="load()">
        <PmField :label="t('admin.search')">
          <PmInput v-model="search" type="search" data-test="admin-companies-search" />
        </PmField>
        <PmButton type="submit">{{ t('admin.searchButton') }}</PmButton>
      </form>
    </PmCard>
    <PmTable
      :columns="[
        { key: 'name', label: t('admin.companies.name') },
        { key: 'status', label: t('admin.status') },
        { key: 'owners', label: t('admin.companies.owners') },
        { key: 'members', label: t('admin.companies.members') },
        { key: 'created', label: t('admin.created') },
      ]"
      :rows="
        companies.map((c) => ({
          id: c.id,
          name: c.name,
          status: c.status,
          owners: c.owners.map((o) => bothNames(o.name, o.displayName, t)).join(', '),
          members: String(c.members),
          created: fullDate(c.createdAt, locale),
        }))
      "
      :row-key="(r) => String(r.id)"
      :row-test="(r) => `admin-company-${r.name}`"
      :caption="t('admin.companies.title')"
      :empty="t('admin.companies.empty')"
      data-test="admin-companies"
    >
      <template #cell-name="{ row }">
        <RouterLink :to="`/admin/companies/${row.id}`" data-test="admin-company-open">{{
          row.name
        }}</RouterLink>
      </template>
      <template #cell-status="{ row }">
        <PmBadge :status="`company.${row.status}` as StatusKey" />
      </template>
    </PmTable>
    <PmButton v-if="cursor" @click="load(true)">{{ t('activity.loadMore') }}</PmButton>

    <PmCard>
      <h2 class="admin-subtitle">{{ t('admin.companies.create') }}</h2>
      <form class="admin-form" data-test="admin-company-create" @submit.prevent="create">
        <PmField :label="t('admin.companies.name')" :error="fields.error('name')" required>
          <PmInput v-model="form.name" data-test="admin-company-name" />
        </PmField>
        <PmField
          :label="t('admin.companies.ownerEmail')"
          :hint="t('admin.companies.ownerEmailHint')"
          :error="fields.error('ownerEmail')"
          required
        >
          <PmInput v-model="form.ownerEmail" type="email" data-test="admin-company-owner" />
        </PmField>
        <PmField :label="t('admin.companies.ownerName')" :error="fields.error('ownerName')">
          <PmInput v-model="form.ownerName" data-test="admin-company-owner-name" />
        </PmField>
        <PmField :label="t('admin.companies.language')">
          <PmSelect
            v-model="form.locale"
            :options="[
              { value: 'en', label: 'English' },
              { value: 'es', label: 'Español' },
            ]"
          />
        </PmField>
        <PmButton
          type="submit"
          variant="primary"
          :loading="creating"
          data-test="admin-company-submit"
          >{{ t('admin.companies.createButton') }}</PmButton
        >
      </form>
    </PmCard>
  </AdminGate>
</template>

<style scoped>
.admin-search {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--sp-3);
}
.admin-subtitle {
  margin: 0 0 var(--sp-4);
  font-size: var(--fs-lg);
}
.admin-form {
  display: grid;
  gap: var(--sp-4);
  max-width: 32rem;
}
</style>
