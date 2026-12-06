<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Plus } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsArchive,
  v1ProjectsIndex,
  v1ProjectsRestore,
  type ProjectResource,
  type RestoreProjectRequestStage,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmEmptyState,
  PmLiveRegion,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import NewProjectDialog from './NewProjectDialog.vue'
import PartnerInvitations from './PartnerInvitations.vue'
import ProjectBoard, { type ArchivedColumn } from './ProjectBoard.vue'
import ProjectFilterBar from './ProjectFilterBar.vue'
import { useCollapsedColumns } from '@/shared/board/useCollapsedColumns'
import { useSlateStore } from './slateStore'
import { filterParams, useProjectFilters } from './useProjectFilters'
import { useProjectMove } from './useProjectMove'
import SlateTabs from './SlateTabs.vue'

/*
 * The development slate (prototype 1674-1692; P2-01, D5): the filter bar and the stage board.
 * One request per filter change, following the cursor up to 500 projects (P10 = A); above that a
 * notice. P2-02: an external sees the projects they are on, read-only (no moving, no New project,
 * no origin or budget filter), and the prototype's "no projects yet" (1595) when there are none.
 *
 * P2-01 P7 = A: an external has Projects, not the Board. The navigation hides it; P2-02 half 2
 * review R7: opened by its address (or after switching to a company where they are external), the
 * page sends them to Projects, as the navigation does, without loading the board.
 */
const { t } = useI18n()
const company = useCompanyStore()
const slate = useSlateStore()
const { filters, active, set, clear } = useProjectFilters()
// Walk F5: a project opened from here comes back here, with the same filters.
const route = useRoute()
watch(
  () => route.fullPath,
  (path) => (slate.returnTo = { kind: 'board', path }),
  { immediate: true },
)

const projects = ref<ProjectResource[]>([])
const loading = ref(true)
const tooMany = ref(false)
const creating = ref(false)
const announcement = ref('')
const external = computed(() => company.active?.role === 'external')
const router = useRouter()
watch(
  external,
  (yes) => {
    if (yes) void router.replace('/projects')
  },
  { immediate: true },
)
const { move } = useProjectMove(projects, (message) => (announcement.value = message))

let request = 0
async function load(): Promise<void> {
  if (!company.activeId || external.value) {
    loading.value = false
    return
  }
  const mine = ++request
  loading.value = true
  await slate.load()
  const limit = slate.meta?.limits.board ?? 500
  const found: ProjectResource[] = []
  let cursor: string | null = null
  do {
    const response = await v1ProjectsIndex({
      ...filterParams(filters.value),
      limit: 100,
      ...(cursor ? { cursor } : {}),
    })
    if (mine !== request) return
    if (response.status !== 200) break
    found.push(...response.data.data)
    cursor = response.data.meta.nextCursor
  } while (cursor && found.length < limit)
  projects.value = found.slice(0, limit)
  tooMany.value = cursor !== null
  loading.value = false
}

/*
 * CH-007 F2: the Archived column. Its count comes with the board (one request, `withTotal`, no
 * cards); expanding it loads its cards, with the board's filters. Dropping a card in asks first,
 * then archives it; dropping an archived card on a stage restores it there (one request).
 */
// CH-011 X7: whether Archived is open is remembered per person (collapsed by default), in the list
// the board keeps for its other columns.
const columnState = useCollapsedColumns('slate', ['archived'])
const archived = reactive<ArchivedColumn>({
  count: 0,
  open: !columnState.isCollapsed('archived'),
  loading: false,
  cards: [],
})
const confirm = useConfirm()
const toast = useToast()
const stageName = (code: string) => t(`slate.stage.${code}`)
let archivedRequest = 0
async function loadArchivedCount(): Promise<void> {
  const mine = ++archivedRequest
  const response = await v1ProjectsIndex({
    ...filterParams(filters.value),
    'filter[archived]': 'only',
    limit: 1,
    withTotal: 'true',
  })
  if (mine === archivedRequest && response.status === 200)
    archived.count = response.data.meta.total ?? 0
}
async function loadArchivedCards(): Promise<void> {
  const mine = ++archivedRequest
  archived.loading = true
  const limit = slate.meta?.limits.board ?? 500
  const found: ProjectResource[] = []
  let cursor: string | null = null
  do {
    const response = await v1ProjectsIndex({
      ...filterParams(filters.value),
      'filter[archived]': 'only',
      limit: 100,
      withTotal: 'true',
      ...(cursor ? { cursor } : {}),
    })
    if (mine !== archivedRequest) return
    if (response.status !== 200) break
    found.push(...response.data.data)
    archived.count = response.data.meta.total ?? found.length
    cursor = response.data.meta.nextCursor
  } while (cursor && found.length < limit)
  archived.cards = found.slice(0, limit)
  archived.loading = false
}
function toggleArchived(): void {
  columnState.toggle('archived')
  archived.open = !archived.open
  if (archived.open) void loadArchivedCards()
}
async function archive(project: ProjectResource): Promise<void> {
  const ok = await confirm({
    title: t('slate.board.archived.confirmTitle'),
    message: t('slate.board.archived.confirm', { title: project.title }),
    confirmLabel: t('slate.board.archived.confirmLabel'),
    danger: true,
  })
  if (!ok) {
    announcement.value = t('slate.board.a11y.cancelled', { title: project.title })
    return
  }
  const response = await v1ProjectsArchive(project.id)
  if (response.status !== 200) {
    toast.show(t('slate.board.archived.failed'), 'error')
    announcement.value = t('slate.board.archived.failed')
    return
  }
  projects.value = projects.value.filter((p) => p.id !== project.id)
  archived.count += 1
  if (archived.open)
    archived.cards = [{ ...project, archivedAt: response.data.data.archivedAt }, ...archived.cards]
  const message = t('slate.board.archived.archived', { title: project.title })
  toast.show(message, 'ok')
  announcement.value = message
}
async function restore(project: ProjectResource, stage: string): Promise<void> {
  const response = await v1ProjectsRestore(project.id, {
    stage: stage as RestoreProjectRequestStage,
  })
  if (response.status !== 200) {
    toast.show(t('slate.board.archived.failed'), 'error')
    announcement.value = t('slate.board.archived.failed')
    return
  }
  const live = response.data.data
  archived.cards = archived.cards.filter((p) => p.id !== project.id)
  archived.count = Math.max(0, archived.count - 1)
  projects.value = [
    { ...project, archivedAt: null, stage: live.stage, stageChangedAt: live.stageChangedAt },
    ...projects.value,
  ]
  const message = t('slate.board.archived.restored', {
    title: project.title,
    stage: stageName(live.stage),
  })
  toast.show(message, 'ok')
  announcement.value = message
}

async function loadAll(): Promise<void> {
  await load()
  if (!company.activeId || external.value) return
  if (archived.open) await loadArchivedCards()
  else await loadArchivedCount()
}

onMounted(loadAll)
watch(() => [company.activeId, filters.value], loadAll, { deep: true })
</script>

<template>
  <div class="slate">
    <SlateTabs />
    <PmPageHeader
      :title="t('slate.board.title')"
      :count="t('slate.board.count', { count: projects.length }, projects.length)"
    >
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
      v-if="external && !loading && projects.length === 0 && !active"
      :title="t('slate.project.externalEmpty')"
      :text="t('slate.project.externalEmptyText')"
      data-test="slate-external"
    />
    <template v-else>
      <PartnerInvitations @accepted="load" />
      <ProjectFilterBar
        :filters="filters"
        :shown="projects.length"
        :external="external"
        @change="set"
        @clear="clear"
      />
      <PmNotice v-if="tooMany" tone="warn" data-test="board-too-many">{{
        t('slate.board.tooMany', { count: slate.meta?.limits.board ?? 500 })
      }}</PmNotice>
      <PmSkeleton v-if="loading && projects.length === 0" :lines="4" />
      <ProjectBoard
        v-else
        :projects="projects"
        :stages="slate.meta?.stages ?? []"
        :can-move="!external"
        :archived="archived"
        @move="move"
        @announce="announcement = $event"
        @archive="archive"
        @restore="restore"
        @toggle-archived="toggleArchived"
      />
      <NewProjectDialog v-if="!external" v-model:open="creating" />
    </template>
    <PmLiveRegion :message="announcement" />
  </div>
</template>

<style scoped>
.slate {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-5);
  min-width: 0;
  min-height: 0;
}
</style>
