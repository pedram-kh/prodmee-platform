<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1TasksCommentsDestroy,
  v1TasksCommentsIndex,
  v1TasksCommentsStore,
  v1TasksDestroy,
  v1TasksShow,
  v1TasksStore,
  v1TasksUpdate,
  type TaskCommentResource,
  type TaskRequest,
  type TaskResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import {
  PmAvatar,
  PmBadge,
  PmButton,
  PmCheckbox,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSelect,
  PmTextarea,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { relativeTime } from '@/shared/time'
import { PRIORITIES, STATUSES } from './tasks'

/*
 * A task's detail (CH-010 T2; prototype taskOpen, L1931–L1960, a dialog): status buttons, every
 * field (editable by its creator, any of its people, owners and admins; read-only otherwise), the
 * comments (anyone who sees it), Delete (its creator, owners and admins; confirmed). When one of its
 * people no longer sees the project (K2) it says who. An archived project's task is marked (P6).
 * CH-011: several people, ticked (X3); with `draft` and no `taskId` it is a new task (X2): the
 * column's status, the page's project and person filled in, created only on Save.
 */
export type TaskDraft = { status: string; projectId: string | null; assigneeIds: string[] }
const props = defineProps<{
  taskId: string | null
  draft?: TaskDraft | null
  people: SelectOption[]
  projects: SelectOption[]
}>()
const emit = defineEmits<{
  close: []
  changed: [task: TaskResource]
  created: [task: TaskResource]
  deleted: [id: string]
  move: [task: TaskResource, status: string]
}>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()

const creating = computed(() => props.taskId === null && !!props.draft)
const open = computed({
  get: () => props.taskId !== null || creating.value,
  set: (value: boolean) => {
    if (!value) emit('close')
  },
})
const task = ref<TaskResource | null>(null)
const comments = ref<TaskCommentResource[]>([])
const form = reactive({
  title: '',
  description: '',
  assigneeIds: [] as string[],
  projectId: '',
  dueOn: '',
  priority: 'medium',
})
const body = ref('')
const saving = ref(false)
const failure = ref<string | null>(null)

function fill(found: TaskResource): void {
  task.value = found
  Object.assign(form, {
    title: found.title,
    description: found.description ?? '',
    assigneeIds: found.assignees.map((p) => p.id),
    projectId: found.project?.id ?? '',
    dueOn: found.dueOn ?? '',
    priority: found.priority,
  })
}

watch(
  () => props.taskId,
  async (id) => {
    task.value = null
    comments.value = []
    failure.value = null
    if (!id) return
    const [shown, listed] = await Promise.all([v1TasksShow(id), v1TasksCommentsIndex(id)])
    if (shown.status === 200) fill(shown.data.data)
    else failure.value = t(errorMessageKey(shown.data, shown.status))
    if (listed.status === 200) comments.value = listed.data.data
  },
  { immediate: true },
)
watch(
  () => (props.taskId === null ? props.draft : null),
  (draft) => {
    if (!draft) return
    failure.value = null
    Object.assign(form, {
      title: '',
      description: '',
      assigneeIds: [...draft.assigneeIds],
      projectId: draft.projectId ?? '',
      dueOn: '',
      priority: 'medium',
    })
  },
  { immediate: true },
)

// The company's people, and anyone already on the task who is not among them (a person kept as they
// were, K2), so a save never drops someone silently.
const peopleOptions = computed<SelectOption[]>(() => {
  const list = [...props.people]
  for (const p of task.value?.assignees ?? [])
    if (!list.some((o) => o.value === p.id)) list.push({ value: p.id, label: p.name })
  return list
})
function toggle(id: string, on: boolean): void {
  form.assigneeIds = on ? [...form.assigneeIds, id] : form.assigneeIds.filter((x) => x !== id)
}
const lostNames = computed(() =>
  (task.value?.assignees ?? []).filter((p) => !p.hasAccess).map((p) => p.name),
)
const projectOptions = computed<SelectOption[]>(() => {
  const list = [{ value: '', label: t('tasks.detail.noProject') }, ...props.projects]
  const p = task.value?.project
  return p && !list.some((o) => o.value === p.id)
    ? [...list, { value: p.id, label: p.title }]
    : list
})
const priorityOptions = computed<SelectOption[]>(() =>
  PRIORITIES.map((p) => ({ value: p, label: t(`tasks.priority.${p}`) })),
)

function fields(): Record<string, unknown> {
  return {
    title: form.title.trim(),
    description: form.description.trim() || null,
    assigneeIds: form.assigneeIds,
    projectId: form.projectId || null,
    dueOn: form.dueOn || null,
    priority: form.priority,
  }
}

async function save(): Promise<void> {
  if (creating.value) return create()
  if (!task.value) return
  saving.value = true
  failure.value = null
  const changes = fields() as unknown as TaskRequest
  const response = await v1TasksUpdate(task.value.id, changes)
  saving.value = false
  if (response.status === 200) {
    fill(response.data.data)
    emit('changed', response.data.data)
    toast.show(t('tasks.detail.saved'), 'ok')
  } else failure.value = t(errorMessageKey(response.data, response.status))
}

async function create(): Promise<void> {
  if (!props.draft || saving.value) return
  saving.value = true
  failure.value = null
  const response = await v1TasksStore({
    ...fields(),
    status: props.draft.status,
  } as unknown as TaskRequest)
  saving.value = false
  if (response.status === 201) {
    toast.show(t('tasks.detail.created'), 'ok')
    emit('created', response.data.data)
  } else failure.value = t(errorMessageKey(response.data, response.status))
}

async function remove(): Promise<void> {
  if (!task.value) return
  const ok = await confirm({
    title: t('tasks.detail.deleteTitle'),
    message: t('tasks.detail.deleteConfirm', { title: task.value.title }),
    confirmLabel: t('tasks.detail.delete'),
    danger: true,
  })
  if (!ok) return
  const id = task.value.id
  const response = await v1TasksDestroy(id)
  if (response.status === 204) {
    toast.show(t('tasks.detail.deleted'), 'ok')
    emit('deleted', id)
  } else toast.show(t('errors.generic'), 'error')
}

async function post(): Promise<void> {
  if (!task.value || !body.value.trim()) return
  const response = await v1TasksCommentsStore(task.value.id, { body: body.value.trim() })
  if (response.status === 201) {
    comments.value = [...comments.value, response.data.data]
    body.value = ''
    task.value = { ...task.value, commentCount: task.value.commentCount + 1 }
    emit('changed', task.value)
  } else toast.show(t('errors.generic'), 'error')
}

async function deleteComment(comment: TaskCommentResource): Promise<void> {
  if (!task.value) return
  const response = await v1TasksCommentsDestroy(task.value.id, comment.id)
  if (response.status === 204) {
    comments.value = comments.value.filter((c) => c.id !== comment.id)
    task.value = { ...task.value, commentCount: Math.max(0, task.value.commentCount - 1) }
    emit('changed', task.value)
  }
}

function setStatus(status: string): void {
  if (task.value && task.value.status !== status) {
    emit('move', task.value, status)
    task.value = { ...task.value, status }
  }
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    size="lg"
    :title="creating ? t('tasks.detail.newTitle') : (task?.title ?? t('tasks.detail.title'))"
  >
    <form
      v-if="creating"
      id="task-form"
      class="detail detail__form"
      data-test="task-new"
      @submit.prevent="save"
    >
      <p class="detail__new-status">
        {{ t('tasks.detail.status') }}:
        <strong data-test="task-new-status">{{ t(`tasks.status.${draft?.status}`) }}</strong>
      </p>
      <PmField :label="t('tasks.detail.titleLabel')" required>
        <PmInput v-model="form.title" maxlength="200" autofocus data-test="task-title" />
      </PmField>
      <div class="detail__row">
        <PmField :label="t('tasks.detail.project')">
          <PmSelect
            v-model="form.projectId"
            :options="projectOptions"
            data-test="task-project-select"
          />
        </PmField>
        <PmField :label="t('tasks.detail.due')">
          <PmInput v-model="form.dueOn" type="date" data-test="task-due-input" />
        </PmField>
        <PmField :label="t('tasks.detail.priority')">
          <PmSelect v-model="form.priority" :options="priorityOptions" data-test="task-priority" />
        </PmField>
      </div>
      <fieldset class="detail__people" data-test="task-assignees">
        <legend class="detail__legend">{{ t('tasks.detail.assignees') }}</legend>
        <p class="detail__hint">{{ t('tasks.detail.assigneesHint') }}</p>
        <div class="detail__ticks">
          <PmCheckbox
            v-for="p in peopleOptions"
            :key="p.value"
            :model-value="form.assigneeIds.includes(p.value)"
            :label="p.label"
            :data-test="`task-assignee-${p.value}`"
            @update:model-value="toggle(p.value, $event)"
          />
        </div>
      </fieldset>
      <PmField :label="t('tasks.detail.description')">
        <PmTextarea v-model="form.description" :rows="3" data-test="task-description" />
      </PmField>
      <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
    </form>
    <div v-else-if="task" class="detail" data-test="task-detail">
      <div class="detail__statuses" role="group" :aria-label="t('tasks.detail.status')">
        <button
          v-for="s in STATUSES"
          :key="s"
          type="button"
          class="detail__status"
          :class="{ 'detail__status--on': task.status === s }"
          :aria-pressed="task.status === s"
          :data-test="`task-status-${s}`"
          @click="setStatus(s)"
        >
          {{ t(`tasks.status.${s}`) }}
        </button>
      </div>
      <PmNotice v-if="task.project?.archived" tone="info" data-test="task-archived">{{
        t('tasks.detail.archivedProject')
      }}</PmNotice>
      <PmNotice v-if="lostNames.length" tone="warn" data-test="task-noaccess-note">{{
        lostNames.length === 1
          ? t('tasks.detail.noAccess', { name: lostNames[0] })
          : t('tasks.detail.noAccessMany', { names: lostNames.join(', ') })
      }}</PmNotice>
      <form v-if="task.can.update" id="task-form" class="detail__form" @submit.prevent="save">
        <PmField :label="t('tasks.detail.titleLabel')" required>
          <PmInput v-model="form.title" maxlength="200" data-test="task-title" />
        </PmField>
        <div class="detail__row">
          <PmField :label="t('tasks.detail.project')">
            <PmSelect
              v-model="form.projectId"
              :options="projectOptions"
              data-test="task-project-select"
            />
          </PmField>
          <PmField :label="t('tasks.detail.due')">
            <PmInput v-model="form.dueOn" type="date" data-test="task-due-input" />
          </PmField>
          <PmField :label="t('tasks.detail.priority')">
            <PmSelect
              v-model="form.priority"
              :options="priorityOptions"
              data-test="task-priority"
            />
          </PmField>
        </div>
        <fieldset class="detail__people" data-test="task-assignees">
          <legend class="detail__legend">{{ t('tasks.detail.assignees') }}</legend>
          <p class="detail__hint">{{ t('tasks.detail.assigneesHint') }}</p>
          <div class="detail__ticks">
            <PmCheckbox
              v-for="p in peopleOptions"
              :key="p.value"
              :model-value="form.assigneeIds.includes(p.value)"
              :label="p.label"
              :data-test="`task-assignee-${p.value}`"
              @update:model-value="toggle(p.value, $event)"
            />
          </div>
        </fieldset>
        <PmField :label="t('tasks.detail.description')">
          <PmTextarea v-model="form.description" :rows="3" data-test="task-description" />
        </PmField>
        <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
      </form>
      <dl v-else class="detail__facts" data-test="task-facts">
        <div>
          <dt>{{ t('tasks.detail.assignees') }}</dt>
          <dd data-test="task-facts-people">
            {{ task.assignees.map((p) => p.name).join(', ') || t('tasks.detail.unassigned') }}
          </dd>
        </div>
        <div>
          <dt>{{ t('tasks.detail.project') }}</dt>
          <dd>{{ task.project?.title ?? t('tasks.detail.noProject') }}</dd>
        </div>
        <div>
          <dt>{{ t('tasks.detail.due') }}</dt>
          <dd>{{ task.dueOn ?? '—' }}</dd>
        </div>
        <div>
          <dt>{{ t('tasks.detail.priority') }}</dt>
          <dd>{{ t(`tasks.priority.${task.priority}`) }}</dd>
        </div>
        <div v-if="task.description" class="detail__wide">
          <dt>{{ t('tasks.detail.description') }}</dt>
          <dd>{{ task.description }}</dd>
        </div>
      </dl>
      <section class="detail__comments" :aria-label="t('tasks.detail.comments')">
        <h3 class="detail__heading">
          {{ t('tasks.detail.comments') }} <PmBadge>{{ comments.length }}</PmBadge>
        </h3>
        <ul v-if="comments.length" class="detail__list">
          <li v-for="c in comments" :key="c.id" class="detail__comment" data-test="task-comment">
            <PmAvatar :name="c.author?.name ?? '?'" :src="c.author?.photo?.sm ?? null" size="sm" />
            <div class="detail__text">
              <p class="detail__who">
                {{ c.author?.name ?? t('tasks.detail.deletedUser') }}
                <span class="detail__when">{{ relativeTime(c.createdAt, locale) }}</span>
              </p>
              <p class="detail__body">{{ c.body }}</p>
            </div>
            <PmButton
              v-if="c.canDelete"
              :icon="Trash2"
              icon-only
              size="sm"
              variant="ghost"
              :label="t('tasks.detail.deleteComment')"
              data-test="task-comment-delete"
              @click="deleteComment(c)"
            />
          </li>
        </ul>
        <form class="detail__post" @submit.prevent="post">
          <label class="visually-hidden" for="task-comment-body">{{
            t('tasks.detail.commentLabel')
          }}</label>
          <PmTextarea
            id="task-comment-body"
            v-model="body"
            :rows="2"
            :placeholder="t('tasks.detail.commentPlaceholder')"
            data-test="task-comment-body"
          />
          <PmButton
            type="submit"
            size="sm"
            :disabled="!body.trim()"
            data-test="task-comment-post"
            >{{ t('tasks.detail.post') }}</PmButton
          >
        </form>
      </section>
    </div>
    <PmNotice v-else-if="failure" tone="error">{{ failure }}</PmNotice>
    <template #footer>
      <PmButton
        v-if="task?.can.delete"
        :icon="Trash2"
        variant="danger"
        data-test="task-delete"
        @click="remove"
        >{{ t('tasks.detail.delete') }}</PmButton
      >
      <PmButton @click="emit('close')">{{ t('ui.close') }}</PmButton>
      <PmButton
        v-if="creating"
        type="submit"
        form="task-form"
        variant="primary"
        :loading="saving"
        :disabled="!form.title.trim()"
        data-test="task-create"
        >{{ t('tasks.detail.create') }}</PmButton
      >
      <PmButton
        v-else-if="task?.can.update"
        type="submit"
        form="task-form"
        variant="primary"
        :loading="saving"
        data-test="task-save"
        >{{ t('tasks.detail.save') }}</PmButton
      >
    </template>
  </PmDialog>
</template>

<style scoped>
.detail {
  display: grid;
  gap: var(--sp-5);
}
.detail__statuses {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
.detail__status {
  padding: var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-sm);
  cursor: pointer;
}
.detail__status--on {
  border-color: var(--red);
  background: var(--red-glow);
  color: var(--text);
}
.detail__status:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.detail__form {
  display: grid;
  gap: var(--sp-4);
}
.detail__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--sp-4);
}
.detail__new-status {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.detail__people {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  border: 0;
}
.detail__legend {
  padding: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
.detail__hint {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.detail__ticks {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr));
  gap: var(--sp-2);
  max-height: 12rem;
  overflow-y: auto;
}
.detail__facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--sp-3);
  margin: 0;
}
.detail__facts dt {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.detail__facts dd {
  margin: 0;
  color: var(--text);
}
.detail__wide {
  grid-column: 1 / -1;
}
.detail__comments {
  display: grid;
  gap: var(--sp-3);
}
.detail__heading {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.detail__list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.detail__comment {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-3);
}
.detail__text {
  flex: 1;
  min-width: 0;
}
.detail__who {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
}
.detail__when {
  margin-left: var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-regular);
}
.detail__body {
  margin: var(--sp-1) 0 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
.detail__post {
  display: grid;
  justify-items: end;
  gap: var(--sp-2);
}
.detail__post > :first-child {
  justify-self: stretch;
}
</style>
