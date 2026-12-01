<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Archive, ChevronLeft, FileQuestion, Pencil, RotateCcw, Share2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1GreenlightShow,
  v1ProjectsArchive,
  v1ProjectsRestore,
  v1ProjectsShow,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmEmptyState,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  PmTabs,
  useConfirm,
  useToast,
  type Tab,
} from '@/shared/design-system'
import ProjectGreenlightButton from '@/doors/greenlight/ProjectGreenlightButton.vue'
import { pipelineOf, type PipelineAnswer } from '@/doors/greenlight/types'
import ProjectTasks from '@/doors/tasks/ProjectTasks.vue'
import ProjectBudget from './ProjectBudget.vue'
import ProjectChecklist from './ProjectChecklist.vue'
import ProjectComments from './ProjectComments.vue'
import { type OnePagerFields } from './OnePager.vue'
import ProjectHeaderCard from './ProjectHeaderCard.vue'
import ProjectOverview from './ProjectOverview.vue'
import ProjectDistribution from './ProjectDistribution.vue'
import ProjectDocuments from './ProjectDocuments.vue'
import ProjectLinks from './ProjectLinks.vue'
import ProjectPartners from './ProjectPartners.vue'
import ProjectPrepro from './ProjectPrepro.vue'
import ProjectProduction from './ProjectProduction.vue'
import ProjectShortlist from './ProjectShortlist.vue'
import ProjectMedia from './ProjectMedia.vue'
import ProjectPeople from './ProjectPeople.vue'
import ProjectTabPanel from './ProjectTabPanel.vue'
import ShareDialog from './ShareDialog.vue'
import SharedProjectPanel from './SharedProjectPanel.vue'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'
import { useIsPhone } from '@/shared/layout/useIsPhone'

/*
 * A project's page, the one-pager (prototype onePagerHTML and openProject, 1734-1741, 2476-2529;
 * P6 = A: a page with its own address, not a modal). The hero (format, stage, title), the hook,
 * concept, why now, references, cast and talent, format details, packaging, the internal strip
 * (stage, budget, notes), then the checklist, links and comments. Edit for those who may; Archive
 * and Restore for owners and admins (the server's `can`). P2-02: the people on it (owners and
 * admins manage them); an external reads it without budget, notes or comments (the server sends
 * none) and changes nothing.
 *
 * States (C3): loading; not here (a project of another company, one an external cannot see, or a
 * wrong address: the API's 404 does not say which); archived (a notice, Restore, nothing
 * editable); a network error (Retry). Switching company goes to the new company's board.
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()
const slate = useSlateStore()
const labels = useSlateLabels()
// On a phone the header has room for icons only; the label stays the button's accessible name.
const isPhone = useIsPhone()

const project = ref<ProjectDetailResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
const busy = ref(false)
const sharing = ref(false)
const id = computed(() => String(route.params.projectId ?? ''))
const external = computed(() => project.value?.audience === 'external')
// P2-02 half 2 (D11): a partner company sees the budget, never notes or origin.
const internal = computed(() => project.value?.audience === 'internal')
// "Owner × Partner" under the title (prototype _coLine, 2472).
const coLine = computed(() =>
  project.value?.sharedBy ? `${project.value.sharedBy.name} × ${company.active?.name ?? ''}` : '',
)
// Walk F5: back to the board or the list the person came from (with its filters); the board on a
// direct load.
const back = computed(() =>
  slate.returnTo?.kind === 'projects'
    ? { label: t('slate.project.backToProjects'), to: slate.returnTo.path }
    : { label: t('slate.project.backToBoard'), to: slate.returnTo?.path ?? '/slate' },
)

/*
 * CH-001 part 5 (DESIGN-SYSTEM.md §11, plan cleared 2026-11-25): the sections behind tabs. A tab is
 * shown only when its whole section is shown to this audience today (the same flags as before).
 * The open tab is `?tab=` on this route (P6 = A: choosing one replaces the address); a missing or
 * hidden tab opens Overview. A tab's panel is rendered the first time it is opened and then kept
 * (C2: nothing typed is lost); opened again, its sections load their data again and the project is
 * fetched again quietly (C1: no stale tab).
 */
type TabKey =
  | 'overview'
  | 'people'
  | 'documents'
  | 'budget'
  | 'talent'
  | 'prepro'
  | 'production'
  | 'post'
  | 'delivery'
  | 'distribution'
  | 'tasks'
/*
 * CH-007 F6 (Pedram 2026-11-30): Greenlight is no longer a tab. Its button sits in the header tools
 * (ProjectGreenlightButton) for the project's own company only (an internal audience, never a
 * partner company or an external), as the tab was; it opens the pipeline on its own page.
 */
const greenlight = ref<PipelineAnswer | null>(null)
async function loadGreenlight(): Promise<void> {
  if (!internal.value || project.value?.sharedBy) {
    greenlight.value = null
    return
  }
  const response = await v1GreenlightShow(id.value)
  greenlight.value = response.status === 200 ? pipelineOf(response.data) : null
}
const showTasks = computed(
  () => internal.value && !project.value?.sharedBy && company.active?.role !== 'external',
)
const showGreenlight = computed(() => internal.value && !project.value?.sharedBy)
const tabs = computed<Tab[]>(() => {
  const p = project.value
  if (!p) return []
  const list: Tab[] = [
    { value: 'overview', label: t('slate.project.tabs.overview') },
    { value: 'people', label: t('slate.project.tabs.people') },
    { value: 'documents', label: t('documents.title') },
  ]
  if (p.can.seeBudget) list.push({ value: 'budget', label: t('budget.title') })
  if (p.can.seeShortlist) list.push({ value: 'talent', label: t('slate.project.tabs.talent') })
  list.push({ value: 'prepro', label: t('prepro.title') })
  list.push({ value: 'production', label: t('production.title') })
  if (p.can.seeMedia) {
    list.push({ value: 'post', label: t('media.titles.post') })
    list.push({ value: 'delivery', label: t('media.titles.delivery') })
  }
  if (p.can.manageDistribution)
    list.push({ value: 'distribution', label: t('slate.project.tabs.distribution') })
  // CH-010: Tasks, at the end, for the project's own company's owners, admins and members (T7).
  if (showTasks.value) list.push({ value: 'tasks', label: t('tasks.title') })
  return list
})
const tab = computed<string>({
  get: () => {
    const asked = typeof route.query.tab === 'string' ? route.query.tab : ''
    return tabs.value.some((x) => x.value === asked) ? asked : 'overview'
  },
  set: (value) => void router.replace({ query: { ...route.query, tab: value } }),
})
// A tab this person does not have (a stale link) or no tab at all: Overview, and the address says
// so, replaced (no history entry, no error).
watch([tabs, () => route.query.tab], ([list, asked]) => {
  // CH-007 F6: an old link to the Greenlight tab opens the pipeline page instead.
  if (asked === 'greenlight' && showGreenlight.value) {
    void router.replace({ name: 'greenlight-pipeline', params: { projectId: id.value } })
    return
  }
  if (list.length && typeof asked === 'string' && !list.some((x) => x.value === asked)) {
    const query = { ...route.query }
    delete query.tab
    void router.replace({ query })
  }
})
const opened = reactive(new Set<string>())
const refresh = reactive<Record<string, number>>({})
const has = (key: TabKey) => opened.has(key)
watch(
  tab,
  (now) => {
    if (opened.has(now)) {
      refresh[now] = (refresh[now] ?? 0) + 1
      void refetch()
    }
    opened.add(now)
  },
  { immediate: true },
)
watch(id, () => {
  opened.clear()
  opened.add(tab.value)
})

/** The project again, without the loading state (a tab opened again; C1). */
async function refetch(): Promise<void> {
  const response = await v1ProjectsShow(id.value)
  if (response.status === 200) project.value = response.data.data
}

async function load(): Promise<void> {
  state.value = 'loading'
  await slate.load()
  const response = await v1ProjectsShow(id.value)
  if (response.status === 200) {
    project.value = response.data.data
    state.value = 'ready'
    void loadGreenlight()
  } else {
    project.value = null
    state.value = response.status === 404 || response.status === 403 ? 'missing' : 'error'
  }
}
onMounted(load)
watch(id, load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void router.replace({ name: 'slate-board' })
  },
)

// The creative one-pager (shared with the client's page, P2-04).
const sheet = computed<OnePagerFields>(() => {
  const p = project.value
  return {
    title: p?.title ?? '',
    format: p?.format ?? null,
    genre: p?.genre ?? null,
    tagline: p?.tagline ?? null,
    logline: p?.logline ?? null,
    concept: p?.concept ?? null,
    whyNow: p?.whyNow ?? null,
    references: p?.references ?? null,
    participants: p?.participants ?? null,
    language: p?.language ?? null,
    episodes: p?.episodes ?? null,
    territory: p?.territory ?? null,
    packaging: p?.packaging ?? null,
    coverHero: p?.cover?.hero ?? null,
  }
})

async function archive(): Promise<void> {
  if (!project.value) return
  const ok = await confirm({
    title: t('slate.project.archiveTitle'),
    message: t('slate.project.archiveConfirm', { title: project.value.title }),
    confirmLabel: t('slate.project.archive'),
    danger: true,
  })
  if (!ok) return
  busy.value = true
  const response = await v1ProjectsArchive(project.value.id)
  busy.value = false
  if (response.status === 200) {
    project.value = response.data.data
    toast.show(t('slate.project.archived', { title: response.data.data.title }), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

async function restore(): Promise<void> {
  if (!project.value) return
  busy.value = true
  const response = await v1ProjectsRestore(project.value.id)
  busy.value = false
  if (response.status === 200) {
    project.value = response.data.data
    toast.show(t('slate.project.restored', { title: response.data.data.title }), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="project">
    <PmPageHeader :title="project?.title ?? t('slate.project.page')">
      <template #actions>
        <PmButton
          :icon="ChevronLeft"
          :to="back.to"
          :icon-only="isPhone"
          :label="isPhone ? back.label : undefined"
          data-test="project-back"
          >{{ isPhone ? '' : back.label }}</PmButton
        >
        <ProjectGreenlightButton
          v-if="showGreenlight && project && !isPhone"
          :project-id="project.id"
          :answer="greenlight"
        />
        <PmButton
          v-if="project?.can.update"
          :icon="Pencil"
          :to="{ name: 'project-edit', params: { projectId: project.id } }"
          :icon-only="isPhone"
          :label="isPhone ? t('slate.project.edit') : undefined"
          data-test="project-edit"
          >{{ isPhone ? '' : t('slate.project.edit') }}</PmButton
        >
        <PmButton
          v-if="project?.can.share"
          :icon="Share2"
          variant="primary"
          :icon-only="isPhone"
          :label="isPhone ? t('share.open') : undefined"
          data-test="project-share"
          @click="sharing = true"
          >{{ isPhone ? '' : t('share.open') }}</PmButton
        >
        <PmButton
          v-if="project?.can.archive"
          :icon="Archive"
          variant="danger"
          :loading="busy"
          :icon-only="isPhone"
          :label="isPhone ? t('slate.project.archive') : undefined"
          data-test="project-archive"
          @click="archive"
          >{{ isPhone ? '' : t('slate.project.archive') }}</PmButton
        >
        <PmButton
          v-if="project?.can.restore"
          :icon="RotateCcw"
          variant="primary"
          :loading="busy"
          data-test="project-restore"
          @click="restore"
          >{{ t('slate.project.restore') }}</PmButton
        >
      </template>
    </PmPageHeader>

    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :icon="FileQuestion"
      :title="t('slate.project.notFound')"
      :text="t('slate.project.notFoundText')"
      data-test="project-missing"
    />
    <div v-if="state === 'missing'" class="project__links">
      <PmButton :to="{ name: 'slate-board' }" data-test="missing-board">{{
        t('shell.nav.board')
      }}</PmButton>
      <PmButton :to="{ name: 'projects' }" data-test="missing-list">{{
        t('shell.nav.projects')
      }}</PmButton>
    </div>
    <template v-else-if="state === 'error'">
      <PmNotice tone="error" data-test="project-error">{{
        t('slate.project.loadFailed')
      }}</PmNotice>
      <PmButton data-test="project-retry" @click="load">{{ t('slate.project.retry') }}</PmButton>
    </template>

    <template v-else-if="project">
      <PmNotice v-if="external" tone="info" data-test="project-external">{{
        t('slate.project.externalNotice')
      }}</PmNotice>
      <PmNotice v-if="project.archivedAt" tone="warn" data-test="project-archived">{{
        project.can.restore
          ? t('slate.project.archivedNotice')
          : t('slate.project.archivedNoticeMember')
      }}</PmNotice>

      <ProjectHeaderCard :sheet="sheet" :stage="project.stage" :stages="slate.meta?.stages ?? []">
        <template #badges>
          <PmBadge v-if="project.archivedAt" status="project.archived" />
          <!-- Phones: Greenlight beside the stage pill, not in the full top bar (TD-073). -->
          <ProjectGreenlightButton
            v-if="showGreenlight && isPhone"
            :project-id="project.id"
            :answer="greenlight"
            size="sm"
          />
        </template>
        <template #coline>
          <p v-if="coLine" class="sheet__co" data-test="project-coline">{{ coLine }}</p>
          <PmBadge v-else-if="project.coprod" tone="info" data-test="project-coprod">{{
            t('partners.coprod')
          }}</PmBadge>
        </template>
      </ProjectHeaderCard>

      <PmTabs v-model="tab" :tabs="tabs" :label="t('slate.project.tabs.label')" keep-mounted>
        <template #overview>
          <ProjectTabPanel v-if="has('overview')" :signal="refresh.overview ?? 0">
            <ProjectOverview
              :sheet="sheet"
              :stage="labels.stage(project.stage)"
              :budget="external ? undefined : labels.budget(project.budgetTier)"
              :production-type="
                project.productionType
                  ? t(`slate.productionType.${project.productionType}`)
                  : undefined
              "
              :notes="internal ? project.notes : undefined"
            >
              <template #main-end>
                <ProjectComments v-if="project.can.comment" :project="project" />
              </template>
              <template #side-end>
                <ProjectChecklist :project="project" @changed="project = $event" />
                <ProjectLinks :project="project" @changed="project = $event" />
              </template>
            </ProjectOverview>
          </ProjectTabPanel>
        </template>
        <template #people>
          <ProjectTabPanel v-if="has('people')" :signal="refresh.people ?? 0">
            <SharedProjectPanel v-if="project.sharedBy" :project="project" />
            <ProjectPeople :project="project" />
            <ProjectPartners v-if="project.can.managePartners" :project="project" @changed="load" />
          </ProjectTabPanel>
        </template>
        <template #documents>
          <ProjectTabPanel v-if="has('documents')" :signal="refresh.documents ?? 0">
            <ProjectDocuments :project="project" />
          </ProjectTabPanel>
        </template>
        <template #budget>
          <ProjectTabPanel v-if="has('budget')" :signal="refresh.budget ?? 0">
            <ProjectBudget :key="`budget-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
        <template #talent>
          <ProjectTabPanel v-if="has('talent')" :signal="refresh.talent ?? 0">
            <ProjectShortlist :key="`shortlist-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
        <template #prepro>
          <ProjectTabPanel v-if="has('prepro')" :signal="refresh.prepro ?? 0">
            <ProjectPrepro :key="`prepro-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
        <template #production>
          <ProjectTabPanel v-if="has('production')" :signal="refresh.production ?? 0">
            <ProjectProduction :key="`production-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
        <template #post>
          <ProjectTabPanel v-if="has('post')" :signal="refresh.post ?? 0">
            <ProjectMedia :key="`post-${project.id}`" :project="project" collection="post" />
          </ProjectTabPanel>
        </template>
        <template #delivery>
          <ProjectTabPanel v-if="has('delivery')" :signal="refresh.delivery ?? 0">
            <ProjectMedia
              :key="`delivery-${project.id}`"
              :project="project"
              collection="delivery"
            />
          </ProjectTabPanel>
        </template>
        <template #distribution>
          <ProjectTabPanel v-if="has('distribution')" :signal="refresh.distribution ?? 0">
            <ProjectDistribution :key="`distribution-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
        <template #tasks>
          <ProjectTabPanel v-if="has('tasks')" :signal="refresh.tasks ?? 0">
            <ProjectTasks :key="`tasks-${project.id}`" :project="project" />
          </ProjectTabPanel>
        </template>
      </PmTabs>
      <ShareDialog v-if="project.can.share" v-model:open="sharing" :project="project" />
    </template>
  </div>
</template>

<style scoped>
.project {
  display: grid;
  gap: var(--sp-6);
  min-width: 0;
}
.project__links {
  display: flex;
  justify-content: center;
  gap: var(--sp-3);
}
.sheet__co {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
:deep(.sheet__hero--cover) .sheet__co {
  color: var(--white);
}
</style>
