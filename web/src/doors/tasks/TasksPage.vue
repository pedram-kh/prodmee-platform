<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import {
  v1CompanyGroupsIndex,
  v1CompanyMembersIndex,
  v1ProjectsIndex,
  type GroupResource,
  type TaskResource,
  type V1TasksIndexParams,
} from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmCheckbox,
  PmField,
  PmLiveRegion,
  PmNotice,
  PmPageHeader,
  PmSelect,
  type SelectOption,
} from '@/shared/design-system'
import TaskBoard from './TaskBoard.vue'
import TaskDetail, { type TaskDraft } from './TaskDetail.vue'
import TaskList from './TaskList.vue'
import { useTasks } from './useTasks'

/*
 * Tasks (CH-010 T2, T3a, T3b; prototype viewSlateTasks, L1876–L1912): "My tasks" first; filters for
 * person, project, group and overdue; tiles (open, overdue, done this week); Board | List; the detail
 * in a dialog. Everything in the address (?view, ?person, ?project, ?group, ?overdue, ?task), so a
 * link, a reload and Back work. The company's own owners, admins and members only (T7).
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const company = useCompanyStore()

const q = (key: string) =>
  typeof route.query[key] === 'string' ? (route.query[key] as string) : ''
const view = computed(() => (q('view') === 'list' ? 'list' : 'board'))
const person = computed(() => q('person') || 'me')
const project = computed(() => q('project'))
const group = computed(() => q('group'))
const overdue = computed(() => q('overdue') === '1')
const openTask = computed(() => q('task') || null)

function set(patch: Record<string, string | null>): void {
  const query: Record<string, string> = {}
  for (const [k, v] of Object.entries({ ...route.query, ...patch })) {
    if (typeof v === 'string' && v !== '') query[k] = v
  }
  void router.replace({ query })
}

const params = (): V1TasksIndexParams => {
  const p: Record<string, string> = {}
  if (person.value !== 'all') p['filter[assignee]'] = person.value
  if (project.value) p['filter[project]'] = project.value
  if (group.value) p['filter[group]'] = group.value
  if (overdue.value) p['filter[overdue]'] = 'true'
  return { ...p, limit: 300 } as V1TasksIndexParams
}
const { tasks, state, load, move, insert, replace, removeLocal } = useTasks(params)

// The filters' choices: the company's people (owners, admins, members), its live projects, groups.
const people = ref<SelectOption[]>([])
const projects = ref<SelectOption[]>([])
const groups = ref<GroupResource[]>([])
async function loadChoices(): Promise<void> {
  const [members, listed, grouped] = await Promise.all([
    v1CompanyMembersIndex({ limit: 100 }),
    v1ProjectsIndex({ limit: 100 }),
    v1CompanyGroupsIndex(),
  ])
  if (members.status === 200)
    people.value = members.data.data
      .filter((m) => m.status === 'active' && m.role !== 'external')
      .map((m) => ({ value: m.user.id, label: m.user.name }))
  if (listed.status === 200)
    projects.value = listed.data.data
      .filter((p) => p.audience === 'internal' && !p.archivedAt)
      .map((p) => ({ value: p.id, label: p.title }))
  if (grouped.status === 200) groups.value = grouped.data.data
}
onMounted(() => Promise.all([load(), loadChoices()]))
watch([person, project, group, overdue, () => company.activeId], () => void load())

const personOptions = computed<SelectOption[]>(() => [
  { value: 'me', label: t('tasks.filters.me') },
  { value: 'all', label: t('tasks.filters.everyone') },
  ...people.value.filter((p) => p.value !== auth.user?.id),
])
const projectOptions = computed<SelectOption[]>(() => [
  { value: '', label: t('tasks.filters.anyProject') },
  ...projects.value,
])
const groupOptions = computed<SelectOption[]>(() => [
  { value: '', label: t('tasks.filters.anyGroup') },
  ...groups.value.map((g) => ({ value: g.id, label: g.name })),
])

const open = computed(() => tasks.value.filter((x) => x.status !== 'done').length)
const late = computed(() => tasks.value.filter((x) => x.overdue).length)
const doneWeek = computed(
  () =>
    tasks.value.filter(
      (x) =>
        x.status === 'done' &&
        x.completedAt &&
        Date.now() - Date.parse(x.completedAt) < 7 * 86_400_000,
    ).length,
)

const message = ref('')
// CH-011 X2: "+ Add a task" opens the dialog with the column's status, the person filtered on (me
// when "me" or "everyone") and the project filtered on; nothing is created until Save.
const draft = ref<TaskDraft | null>(null)
function create(status: string): void {
  const assignee = person.value === 'me' || person.value === 'all' ? auth.user?.id : person.value
  draft.value = {
    status,
    projectId: project.value || null,
    assigneeIds: assignee ? [assignee] : [],
  }
}
function created(task: TaskResource): void {
  draft.value = null
  insert(task)
}
function close(): void {
  draft.value = null
  set({ task: null })
}
function changed(task: TaskResource): void {
  replace(task)
}
function deleted(id: string): void {
  removeLocal(id)
  set({ task: null })
}
</script>

<template>
  <div class="tasks">
    <PmPageHeader :title="t('tasks.title')" :count="String(open)" />
    <nav class="tasks__views" :aria-label="t('tasks.views.label')" data-test="task-views">
      <RouterLink
        v-for="v in ['board', 'list']"
        :key="v"
        :to="{ query: { ...route.query, view: v } }"
        class="tasks__view"
        :class="{ 'tasks__view--on': view === v }"
        :aria-current="view === v ? 'page' : undefined"
        :data-test="`task-view-${v}`"
        >{{ t(`tasks.views.${v}`) }}</RouterLink
      >
    </nav>
    <div class="tasks__filters" data-test="task-filters">
      <PmField :label="t('tasks.filters.person')">
        <PmSelect
          :model-value="person"
          :options="personOptions"
          data-test="task-filter-person"
          @update:model-value="set({ person: $event === 'me' ? null : $event })"
        />
      </PmField>
      <PmField :label="t('tasks.filters.project')">
        <PmSelect
          :model-value="project"
          :options="projectOptions"
          data-test="task-filter-project"
          @update:model-value="set({ project: $event })"
        />
      </PmField>
      <PmField v-if="groups.length" :label="t('tasks.filters.group')">
        <PmSelect
          :model-value="group"
          :options="groupOptions"
          data-test="task-filter-group"
          @update:model-value="set({ group: $event })"
        />
      </PmField>
      <PmCheckbox
        :model-value="overdue"
        :label="t('tasks.filters.overdue')"
        data-test="task-filter-overdue"
        @update:model-value="set({ overdue: $event ? '1' : null })"
      />
    </div>
    <dl class="tasks__tiles" data-test="task-tiles">
      <div class="tasks__tile">
        <dt>{{ t('tasks.tiles.open') }}</dt>
        <dd>{{ open }}</dd>
      </div>
      <div class="tasks__tile" :class="{ 'tasks__tile--over': late > 0 }">
        <dt>{{ t('tasks.tiles.overdue') }}</dt>
        <dd>{{ late }}</dd>
      </div>
      <div class="tasks__tile">
        <dt>{{ t('tasks.tiles.doneWeek') }}</dt>
        <dd>{{ doneWeek }}</dd>
      </div>
    </dl>
    <PmNotice v-if="state === 'error'" tone="error">{{ t('tasks.loadFailed') }}</PmNotice>
    <TaskBoard
      v-else-if="view === 'board'"
      :tasks="tasks"
      @move="move"
      @open="(task) => set({ task: task.id })"
      @create="create"
      @announce="message = $event"
    />
    <TaskList
      v-else
      :tasks="tasks"
      :empty="person === 'me' ? t('tasks.list.emptyMine') : t('tasks.list.empty')"
      @open="(task) => set({ task: task.id })"
    />
    <PmLiveRegion :message="message" />
    <TaskDetail
      :task-id="openTask"
      :draft="draft"
      :people="people"
      :projects="projects"
      @close="close"
      @created="created"
      @changed="changed"
      @deleted="deleted"
      @move="move"
    />
  </div>
</template>

<style scoped>
.tasks {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-5);
  min-height: 0;
}
.tasks__views {
  display: flex;
  gap: var(--sp-6);
  border-bottom: var(--hairline) solid var(--border);
}
.tasks__view {
  margin-bottom: calc(var(--hairline) * -1);
  padding: var(--sp-3) 0;
  border-bottom: var(--bw-top-accent) solid transparent;
  color: var(--text2);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-decoration: none;
}
.tasks__view:hover {
  color: var(--text);
}
.tasks__view--on {
  border-bottom-color: var(--red);
  color: var(--text);
}
.tasks__view:focus-visible {
  border-radius: var(--r-sm);
  outline: none;
  box-shadow: var(--focus-ring);
}
.tasks__filters {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-4);
}
.tasks__filters > * {
  min-width: 12rem;
}
.tasks__tiles {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--sp-4);
  margin: 0;
}
.tasks__tile {
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  background: var(--card);
}
.tasks__tile dt {
  color: var(--text2);
  font-size: var(--fs-xs);
}
.tasks__tile dd {
  margin: var(--sp-1) 0 0;
  color: var(--text);
  font-size: var(--fs-xl);
  font-weight: var(--fw-semibold);
  font-variant-numeric: tabular-nums;
}
.tasks__tile--over dd {
  color: var(--danger-text);
}
</style>
