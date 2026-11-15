<script setup lang="ts">
import { computed, ref } from 'vue'
import { ChevronLeft, ChevronRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1AdminUsage, type V1AdminUsage200Data } from '@/api/generated/prodmee'
import { PmButton, PmCard, PmIcon, PmTable } from '@/shared/design-system'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'
import { MODEL_LABELS, count, money } from './format'

/*
 * Sícala across the platform (P1-07, D4, TD-038): per company and model for a month, at list
 * prices. "Prodmee's cost" is the platform key's spend; a company's own key is theirs.
 */
const admin = useAdminStore()
const { t, locale } = useI18n()
const usage = ref<V1AdminUsage200Data | null>(null)
const month = ref(new Date().toISOString().slice(0, 7))
const label = computed(() =>
  new Date(`${month.value}-01T00:00:00Z`).toLocaleDateString(locale.value, {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }),
)

async function load(): Promise<void> {
  const response = await admin.read(() => v1AdminUsage({ month: month.value }))
  if (response.status === 200) usage.value = response.data.data
}
function shift(delta: number): void {
  const d = new Date(`${month.value}-01T00:00:00Z`)
  d.setUTCMonth(d.getUTCMonth() + delta)
  month.value = d.toISOString().slice(0, 7)
  void load()
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())
</script>

<template>
  <AdminGate :title="t('admin.usage.title')">
    <div class="admin-month">
      <PmButton
        size="sm"
        variant="ghost"
        :aria-label="t('sicalaSettings.usage.previous')"
        @click="shift(-1)"
      >
        <PmIcon :icon="ChevronLeft" size="sm" />
      </PmButton>
      <strong data-test="admin-usage-month">{{ label }}</strong>
      <PmButton
        size="sm"
        variant="ghost"
        :aria-label="t('sicalaSettings.usage.next')"
        @click="shift(1)"
      >
        <PmIcon :icon="ChevronRight" size="sm" />
      </PmButton>
    </div>
    <template v-if="usage">
      <PmCard>
        <dl class="admin-totals" data-test="admin-usage-totals">
          <div>
            <dt>{{ t('admin.usage.calls') }}</dt>
            <dd>{{ count(usage.totals.calls, locale) }}</dd>
          </div>
          <div>
            <dt>{{ t('admin.usage.cost') }}</dt>
            <dd>{{ money(usage.totals.costMicros, locale) }}</dd>
          </div>
          <div>
            <dt>{{ t('admin.usage.platformCost') }}</dt>
            <dd>{{ money(usage.totals.platformCostMicros, locale) }}</dd>
          </div>
        </dl>
      </PmCard>
      <PmTable
        :columns="[
          { key: 'company', label: t('admin.companies.name') },
          { key: 'model', label: t('admin.usage.model') },
          { key: 'calls', label: t('admin.usage.calls') },
          { key: 'tokens', label: t('admin.usage.tokens') },
          { key: 'cost', label: t('admin.usage.cost') },
          { key: 'platform', label: t('admin.usage.platformCost') },
        ]"
        :rows="
          usage.rows.map((r) => ({
            id: `${r.companyId}-${r.model}`,
            companyId: r.companyId,
            company: r.companyName ?? '—',
            model: MODEL_LABELS[r.model] ?? r.model,
            calls: count(r.calls, locale),
            tokens: count(
              r.inputTokens + r.outputTokens + r.cacheReadTokens + r.cacheWriteTokens,
              locale,
            ),
            cost: money(r.costMicros, locale),
            platform: money(r.platformCostMicros, locale),
          }))
        "
        :row-key="(r) => String(r.id)"
        :caption="t('admin.usage.title')"
        :empty="t('admin.usage.empty')"
        data-test="admin-usage"
      >
        <template #cell-company="{ row }">
          <RouterLink :to="`/admin/companies/${row.companyId}`">{{ row.company }}</RouterLink>
        </template>
      </PmTable>
    </template>
  </AdminGate>
</template>

<style scoped>
.admin-month {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
}
.admin-totals {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr));
  gap: var(--sp-4);
  margin: 0;
}
.admin-totals dt {
  color: var(--text3);
  font-size: var(--fs-sm);
}
.admin-totals dd {
  margin: 0;
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
}
</style>
