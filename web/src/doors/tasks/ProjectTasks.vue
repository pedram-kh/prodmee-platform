<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import {
  v1CompanyMembersIndex,
  type TaskRequest,
  type TaskResource,
  type V1TasksIndexParams,
} from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { PmButton, PmNotice, type SelectOption } from '@/shared/design-system'
import TaskDetail from './TaskDetail.vue'
import TaskList from './TaskList.vue'
import { useTasks } from './useTasks'

/*
 * A project's Tasks tab (CH-010 plan "Project page"; DESIGN-SYSTEM §11): the project's tasks as the
 * list, with a quick add preset to this project (assigned to me, To do). The detail opens by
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
const { tasks, state, adding, load, move, add, replace, removeLocal } = useTasks(params)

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

const draft = ref('')
async function quickAdd(): Promise<void> {
  const title = draft.value.trim()
  if (!title || adding.value) return
  const made = await add({
    title,
    status: 'todo',
    assigneeId: auth.user?.id ?? null,
    projectId: props.project.id,
  } as unknown as TaskRequest)
  if (made) draft.value = ''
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
    <form class="ptasks__add" @submit.prevent="quickAdd">
      <label class="visually-hidden" for="project-task-add">{{
        t('tasks.project.addLabel')
      }}</label>
      <input
        id="project-task-add"
        v-model="draft"
        class="ptasks__input"
        maxlength="200"
        :placeholder="t('tasks.project.addPlaceholder')"
        data-test="project-task-add"
      />
      <PmButton
        type="submit"
        size="sm"
        :loading="adding"
        :disabled="!draft.trim()"
        data-test="project-task-add-submit"
        >{{ t('tasks.project.add') }}</PmButton
      >
    </form>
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
      :people="people"
      :projects="projects"
      @close="show(null)"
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
.ptasks__input {
  flex: 1;
  min-width: 0;
  min-height: var(--control-h);
  padding: 0 var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: var(--card);
  color: var(--text);
  font: inherit;
  font-size: var(--fs-sm);
}
.ptasks__input:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
