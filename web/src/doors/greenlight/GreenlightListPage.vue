<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Gavel } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1GreenlightIndex,
  type GreenlightRowResource,
  type V1GreenlightIndexParams,
} from '@/api/generated/prodmee'
import { useSlateLabels } from '@/doors/slate/labels'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmEmptyState,
  PmField,
  PmNotice,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmTable,
  type Column,
} from '@/shared/design-system'
import { shortDate } from '@/shared/time'
import { STAGES } from './types'
import SlateTabs from '@/doors/slate/SlateTabs.vue'

/*
 * P3 (P9 = A, not in the prototype): the Greenlight page. The company's pipelines this person may
 * view (the API's own list: those who see the project, its approvers and the committee), with the
 * stage, the status pill, "Waiting for your vote" and when it changed; filtered by stage and status.
 * A row opens the project's Greenlight tab, or the pipeline-only page for someone not on the
 * project (C1). The data-table pattern (DESIGN-SYSTEM.md §5) with its four states.
 */
const { t, locale } = useI18n()
const labels = useSlateLabels()
const company = useCompanyStore()

const rows = ref<GreenlightRowResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const stage = ref('')
const status = ref('')
const filtered = computed(() => stage.value !== '' || status.value !== '')

async function load(): Promise<void> {
  state.value = 'loading'
  const params: V1GreenlightIndexParams = {}
  if (stage.value) params.stage = stage.value as V1GreenlightIndexParams['stage']
  if (status.value) params.status = status.value as V1GreenlightIndexParams['status']
  const response = await v1GreenlightIndex(params)
  if (response.status === 200) {
    rows.value = response.data.data
    state.value = 'ready'
  } else state.value = 'error'
}
onMounted(load)
watch([stage, status], load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void load()
  },
)

const stageOptions = computed(() => [
  { value: '', label: t('greenlight.list.filters.allStages') },
  ...STAGES.map((s) => ({ value: s, label: t(`greenlight.stages.${s}`) })),
])
const statusOptions = computed(() => [
  { value: '', label: t('greenlight.list.filters.allStatuses') },
  ...(['open', 'greenlit', 'passed'] as const).map((s) => ({
    value: s,
    label: t(`greenlight.statuses.${s}`),
  })),
])
const columns = computed<Column[]>(() => [
  { key: 'title', label: t('greenlight.list.columns.project') },
  { key: 'stage', label: t('greenlight.list.columns.stage') },
  { key: 'status', label: t('greenlight.list.columns.status') },
  { key: 'updated', label: t('greenlight.list.columns.updated') },
])

// CH-007 F6: a row opens the one pipeline page, for everyone (the project page has no tab for it).
function target(row: GreenlightRowResource) {
  return { name: 'greenlight-pipeline', params: { projectId: row.projectId } }
}
const asRow = (r: GreenlightRowResource) => r as unknown as Record<string, unknown>
const of = (r: Record<string, unknown>) => r as unknown as GreenlightRowResource
const facts = (r: GreenlightRowResource) =>
  [labels.format(r.format), labels.genre(r.genre)].filter(Boolean).join(' · ')
</script>

<template>
  <div class="gllist">
    <SlateTabs />
    <PmPageHeader
      :title="t('shell.nav.greenlight')"
      :count="
        state === 'ready' ? t('greenlight.list.count', { n: rows.length }, rows.length) : undefined
      "
    />
    <div class="gllist__filters">
      <PmField :label="t('greenlight.list.filters.stage')">
        <PmSelect v-model="stage" :options="stageOptions" size="sm" data-test="gl-filter-stage" />
      </PmField>
      <PmField :label="t('greenlight.list.filters.status')">
        <PmSelect
          v-model="status"
          :options="statusOptions"
          size="sm"
          data-test="gl-filter-status"
        />
      </PmField>
    </div>

    <PmSkeleton v-if="state === 'loading'" :lines="4" />
    <template v-else-if="state === 'error'">
      <PmNotice tone="error" data-test="gl-list-error">{{
        t('greenlight.list.loadFailed')
      }}</PmNotice>
      <div>
        <PmButton data-test="gl-list-retry" @click="load">{{
          t('greenlight.pipeline.retry')
        }}</PmButton>
      </div>
    </template>
    <PmEmptyState
      v-else-if="rows.length === 0 && !filtered"
      :icon="Gavel"
      :title="t('greenlight.list.emptyTitle')"
      :text="t('greenlight.list.emptyText')"
      data-test="gl-list-empty"
    />
    <template v-else>
      <PmTable
        :columns="columns"
        :rows="rows.map(asRow)"
        :row-key="(r) => String(r.projectId)"
        :row-test="(r) => `gl-row-${String(r.projectId)}`"
        :caption="t('greenlight.list.caption')"
        :empty="t('greenlight.list.emptyFiltered')"
      >
        <template #cell-title="{ row }">
          <span class="gllist__project">
            <RouterLink :to="target(of(row))" class="gllist__title" data-test="gl-row-open">{{
              of(row).title
            }}</RouterLink>
            <span v-if="facts(of(row))" class="gllist__facts">{{ facts(of(row)) }}</span>
            <span class="gllist__chips">
              <PmBadge v-if="of(row).waitingForMe" tone="accent" data-test="gl-row-waiting">{{
                t('greenlight.list.waiting')
              }}</PmBadge>
              <PmBadge v-if="of(row).archived" status="project.archived" />
            </span>
          </span>
        </template>
        <template #cell-stage="{ row }">{{ t(`greenlight.stages.${of(row).stage}`) }}</template>
        <template #cell-status="{ row }">
          <PmBadge
            :status="`greenlight.${of(row).status as 'open' | 'greenlit' | 'passed'}`"
            data-test="gl-row-status"
          />
        </template>
        <template #cell-updated="{ row }">{{ shortDate(of(row).updatedAt, locale) }}</template>
      </PmTable>
      <p class="gllist__showing">
        {{ t('greenlight.list.showing', { n: rows.length, total: rows.length }) }}
      </p>
    </template>
  </div>
</template>

<style scoped>
.gllist {
  display: grid;
  gap: var(--sp-5);
  min-width: 0;
}
.gllist__filters {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-4);
}
.gllist__project {
  display: grid;
  gap: var(--sp-1);
  min-width: 0;
}
.gllist__title {
  color: var(--text);
  font-weight: var(--fw-semibold);
  overflow-wrap: anywhere;
}
.gllist__facts,
.gllist__showing {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.gllist__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
.gllist__chips:empty {
  display: none;
}
</style>
