<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Plus } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsIndex, type ProjectResource } from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmEmptyState,
  PmPageHeader,
  PmSkeleton,
  PmTable,
  type Column,
} from '@/shared/design-system'
import GreenlightCardPill from '@/doors/greenlight/GreenlightCardPill.vue'
import { shortDate } from '@/shared/time'
import NewProjectDialog from './NewProjectDialog.vue'
import PartnersMark from './PartnersMark.vue'
import PeopleStack from './PeopleStack.vue'
import ProjectFilterBar from './ProjectFilterBar.vue'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'
import { filterParams, useProjectFilters } from './useProjectFilters'
import SlateTabs from './SlateTabs.vue'

/*
 * Every project in a table (P2-01, D6; not in the prototype, whose Slate is the board only): the
 * board's filters plus stage and "Archived" (the only place archived projects are listed). 50 a
 * page, newest moves first. P2-02: a People column; an external sees the projects they are on,
 * without the budget column or filters, and "no projects yet" when there are none.
 */
const { t, locale } = useI18n()
const company = useCompanyStore()
const slate = useSlateStore()
const labels = useSlateLabels()
const { filters, active, set, clear } = useProjectFilters()
// Walk F5: a project opened from here comes back here, with the same filters.
const route = useRoute()
watch(
  () => route.fullPath,
  (path) => (slate.returnTo = { kind: 'projects', path }),
  { immediate: true },
)

const rows = ref<ProjectResource[]>([])
const cursor = ref<string | null>(null)
const loading = ref(true)
const creating = ref(false)
const external = computed(() => company.active?.role === 'external')

const columns = computed<Column[]>(() =>
  [
    { key: 'title', label: t('slate.list.columns.title') },
    { key: 'stage', label: t('slate.list.columns.stage') },
    { key: 'format', label: t('slate.list.columns.format') },
    { key: 'genre', label: t('slate.list.columns.genre') },
    { key: 'budget', label: t('slate.list.columns.budget') },
    { key: 'people', label: t('slate.list.columns.people') },
    { key: 'updated', label: t('slate.list.columns.updated') },
  ].filter((c) => !(external.value && c.key === 'budget')),
)

let request = 0
async function load(more = false): Promise<void> {
  if (!company.activeId) {
    loading.value = false
    return
  }
  const mine = ++request
  if (!more) loading.value = true
  await slate.load()
  const response = await v1ProjectsIndex({
    ...filterParams(filters.value),
    limit: 50,
    ...(more && cursor.value ? { cursor: cursor.value } : {}),
  })
  if (mine !== request || response.status !== 200) return
  rows.value = more ? [...rows.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor
  loading.value = false
}

onMounted(() => load())
watch(
  () => [company.activeId, filters.value],
  () => load(),
  { deep: true },
)

const asRow = (p: ProjectResource) => p as unknown as Record<string, unknown>
const project = (row: Record<string, unknown>) => row as unknown as ProjectResource
// CH-009 F11d: the row's tag from the production type ("Coprod", "Service"; nothing for Proprietary).
const productionTag = (p: ProjectResource) => labels.productionTag(p.productionType)
</script>

<template>
  <div class="projects">
    <SlateTabs />
    <PmPageHeader :title="t('slate.list.title')">
      <template #actions>
        <PmButton
          v-if="!external"
          variant="primary"
          :icon="Plus"
          data-test="new-project"
          @click="creating = true"
          >{{ t('slate.project.new') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmEmptyState
      v-if="external && !loading && rows.length === 0 && !active"
      :title="t('slate.project.externalEmpty')"
      :text="t('slate.project.externalEmptyText')"
      data-test="slate-external"
    />
    <template v-else>
      <ProjectFilterBar
        :filters="filters"
        :shown="rows.length"
        with-stage
        :external="external"
        @change="set"
        @clear="clear"
      />
      <PmSkeleton v-if="loading" :lines="4" />
      <PmTable
        v-else
        :columns="columns"
        :rows="rows.map(asRow)"
        :row-key="(r) => String(r.id)"
        :row-test="(r) => `project-row-${String(r.id)}`"
        :caption="t('slate.list.title')"
        :empty="t('slate.filters.noMatches')"
      >
        <template #cell-title="{ row }">
          <RouterLink
            :to="{ name: 'project', params: { projectId: String(row.id) } }"
            class="projects__title"
            >{{ project(row).title }}</RouterLink
          >
          <PmBadge v-if="project(row).archivedAt" status="project.archived" />
          <PmBadge v-if="productionTag(project(row))" tone="info" data-test="row-coprod">{{
            productionTag(project(row))
          }}</PmBadge>
          <PartnersMark v-if="project(row).partners.length > 0" :partners="project(row).partners" />
          <GreenlightCardPill
            v-if="project(row).greenlight"
            :greenlight="project(row).greenlight"
          />
          <span v-if="project(row).sharedBy" class="projects__owner mono">{{
            project(row).sharedBy?.name
          }}</span>
        </template>
        <template #cell-stage="{ row }">{{ labels.stage(project(row).stage) }}</template>
        <template #cell-format="{ row }">{{ labels.format(project(row).format) }}</template>
        <template #cell-genre="{ row }">{{ labels.genre(project(row).genre) }}</template>
        <template #cell-budget="{ row }">{{ labels.budget(project(row).budgetTier) }}</template>
        <template #cell-people="{ row }"
          ><PeopleStack :people="project(row).people" :count="project(row).peopleCount"
        /></template>
        <template #cell-updated="{ row }">{{ shortDate(project(row).updatedAt, locale) }}</template>
      </PmTable>
      <PmButton v-if="cursor" data-test="projects-more" @click="load(true)">{{
        t('slate.list.more')
      }}</PmButton>
      <NewProjectDialog v-if="!external" v-model:open="creating" />
    </template>
  </div>
</template>

<style scoped>
.projects {
  display: grid;
  gap: var(--sp-5);
  min-width: 0;
}
.projects__owner {
  margin-left: var(--sp-2);
  color: var(--text2);
  font-size: var(--fs-2xs);
  text-transform: uppercase;
}
.projects__title {
  margin-right: var(--sp-2);
  color: var(--text);
  font-weight: var(--fw-semibold);
}
</style>
