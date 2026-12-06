<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import {
  v1CompanyMembersIndex,
  type TaskResource,
  type V1TasksIndexParams,
} from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { PmButton, PmNotice, type SelectOption } from '@/shared/design-system'
import TaskDetail, { type TaskDraft } from './TaskDetail.vue'
import TaskList from './TaskList.vue'
import { useTasks } from './useTasks'

/*
 * A project's Tasks tab (CH-010 plan "Project page"; DESIGN-SYSTEM §11): the project's tasks as the
 * list, with "+ Add a task" (CH-011 X2: the dialog, preset to this project, me and To do; created on
 * Save). The detail opens by
 * `?task=` on the project's address, as on the Tasks page. Shown to the project's own company only.
 */
// Only the project's id and title are used (the page passes its full project).
const props = defineProps<{ project: { id: string; title: string } }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const params = (): V1TasksIndexParams =>
  ({ 'filter[project]': props.project.id, limit: 300 }) as unknown as V1TasksIndexParams
const { tasks, state, load, move, insert, replace, removeLocal } = useTasks(params)

const people = ref<SelectOption[]>([])
const projects = computed<SelectOption[]>(() => [
  { value: props.project.id, label: props.project.title },
])
onMounted(async () => {
  void load()
  const members = await v1CompanyMembersIndex({ limit: 100 })
  if (members.status === 200)
    people.value = members.data.data
      .filter((m) => m.status === 'active' && m.role !== 'external')
      .map((m) => ({ value: m.user.id, label: m.user.name }))
})

const openTask = computed(() => (typeof route.query.task === 'string' ? route.query.task : null))
function show(id: string | null): void {
  const query = { ...route.query }
  if (id) query.task = id
  else delete query.task
  void router.replace({ query })
}

const draft = ref<TaskDraft | null>(null)
function create(): void {
  draft.value = {
    status: 'todo',
    projectId: props.project.id,
    assigneeIds: auth.user?.id ? [auth.user.id] : [],
  }
}
function created(task: TaskResource): void {
  draft.value = null
  if (task.project?.id === props.project.id) insert(task)
}
function close(): void {
  draft.value = null
  show(null)
}
function deleted(id: string): void {
  removeLocal(id)
  show(null)
}
function changed(task: TaskResource): void {
  if (task.project?.id === props.project.id) replace(task)
  else removeLocal(task.id)
}
</script>

<template>
  <section class="ptasks" data-test="project-tasks">
    <div class="ptasks__add">
      <PmButton size="sm" data-test="project-task-add" @click="create">{{
        t('tasks.project.add')
      }}</PmButton>
    </div>
    <PmNotice v-if="state === 'error'" tone="error">{{ t('tasks.loadFailed') }}</PmNotice>
    <TaskList
      v-else
      :tasks="tasks"
      hide-project
      :empty="t('tasks.project.empty')"
      @open="(task) => show(task.id)"
    />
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
  </section>
</template>

<style scoped>
.ptasks {
  display: grid;
  gap: var(--sp-4);
  min-width: 0;
}
.ptasks__add {
  display: flex;
  gap: var(--sp-3);
}
</style>
