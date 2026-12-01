<script setup lang="ts">
import { computed } from 'vue'
import { MessageSquare, MoreHorizontal } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { TaskResource } from '@/api/generated/prodmee'
import { PmAvatar, PmButton, PmMenu, type MenuItem } from '@/shared/design-system'
import { dueLabel, STATUSES } from './tasks'

/*
 * A task card (CH-010 T2; prototype tkCard2, L1859–L1875): the priority dot, the title (struck when
 * done), the due label (overdue in danger, today in warning), the project, the assignee's avatar
 * (marked when they no longer have access, K2), the comment count, and the ⋯ menu that moves the
 * card (the only way on a phone, as the project board). The title opens the detail.
 */
const props = defineProps<{
  task: TaskResource
  draggable: boolean
  picked: boolean
  hint?: string
}>()
const emit = defineEmits<{
  open: []
  move: [status: string]
  dragstart: [event: DragEvent]
  dragend: []
  keydown: [event: KeyboardEvent]
  focus: []
  blur: []
  pointerdown: []
}>()
const { t } = useI18n()

const due = computed(() => dueLabel(props.task, t))
const dueTone = computed(() => {
  if (props.task.status === 'done' || !props.task.dueOn) return ''
  if (props.task.overdue) return 'card__due--over'
  return due.value === t('tasks.due.today') ? 'card__due--today' : ''
})
const items = computed<MenuItem[]>(() =>
  STATUSES.filter((s) => s !== props.task.status).map((s) => ({
    key: s,
    label: t('tasks.card.moveTo', { status: t(`tasks.status.${s}`) }),
  })),
)
</script>

<template>
  <article
    class="card"
    :class="{ 'card--done': task.status === 'done', 'card--picked': picked }"
    :data-task="task.id"
    :data-test="`task-${task.id}`"
    :draggable="draggable"
    @dragstart="emit('dragstart', $event)"
    @dragend="emit('dragend')"
  >
    <div class="card__top">
      <span
        class="card__prio"
        :class="`card__prio--${task.priority}`"
        :title="t(`tasks.priority.${task.priority}`)"
        aria-hidden="true"
      />
      <button
        type="button"
        class="card__title"
        :aria-describedby="hint ? `hint-${task.id}` : undefined"
        data-test="task-open"
        @click="emit('open')"
        @keydown="emit('keydown', $event)"
        @focus="emit('focus')"
        @blur="emit('blur')"
        @pointerdown="emit('pointerdown')"
      >
        <span class="visually-hidden">{{ t(`tasks.priority.${task.priority}`) }}: </span
        >{{ task.title }}
      </button>
      <PmMenu
        :items="items"
        align="end"
        :heading="t('tasks.card.moveHeading')"
        @select="emit('move', $event)"
      >
        <template #trigger>
          <PmButton
            :icon="MoreHorizontal"
            icon-only
            size="sm"
            variant="ghost"
            :label="t('tasks.card.menu', { title: task.title })"
            data-test="task-move"
          />
        </template>
      </PmMenu>
    </div>
    <p v-if="hint" :id="`hint-${task.id}`" class="card__hint">{{ hint }}</p>
    <div class="card__meta">
      <span v-if="due" class="card__due" :class="dueTone" data-test="task-due">{{ due }}</span>
      <span v-if="task.project" class="card__project" data-test="task-project">{{
        task.project.title
      }}</span>
    </div>
    <div class="card__foot">
      <span v-if="task.assignee" class="card__who">
        <PmAvatar :name="task.assignee.name" :src="task.assignee.photo?.sm ?? null" size="sm" />
        <span class="card__name">{{ task.assignee.name }}</span>
        <span
          v-if="task.assigneeHasAccess === false"
          class="card__noaccess"
          data-test="task-noaccess"
          >{{ t('tasks.card.noAccess') }}</span
        >
      </span>
      <span v-else class="card__name card__name--none">{{ t('tasks.card.unassigned') }}</span>
      <span
        v-if="task.commentCount"
        class="card__comments"
        :title="t('tasks.card.comments', { n: task.commentCount })"
      >
        <MessageSquare :size="12" aria-hidden="true" />{{ task.commentCount }}
        <span class="visually-hidden">{{
          t('tasks.card.comments', { n: task.commentCount })
        }}</span>
      </span>
    </div>
  </article>
</template>

<style scoped>
.card {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  background: var(--card);
}
.card--picked {
  box-shadow: var(--focus-ring);
}
.card__top {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-2);
}
.card__prio {
  flex: none;
  width: var(--dot-sm);
  height: var(--dot-sm);
  margin-top: var(--sp-2);
  border-radius: var(--r-pill);
}
.card__prio--high {
  background: var(--danger);
}
.card__prio--medium {
  background: var(--warn);
}
.card__prio--low {
  background: var(--text3);
}
.card__title {
  flex: 1;
  min-width: 0;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
  text-align: left;
  overflow-wrap: anywhere;
  cursor: pointer;
}
.card__title:focus-visible {
  border-radius: var(--r-sm);
  outline: none;
  box-shadow: var(--focus-ring);
}
.card--done .card__title {
  color: var(--text3);
  text-decoration: line-through;
}
.card__hint {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.card__meta,
.card__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
  font-size: var(--fs-xs);
}
.card__foot {
  justify-content: space-between;
}
.card__due {
  color: var(--text2);
  font-weight: var(--fw-medium);
}
.card__due--over {
  color: var(--danger-text);
}
.card__due--today {
  color: var(--warn);
}
.card__project {
  overflow: hidden;
  max-width: 100%;
  padding: 0 var(--sp-2);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text2);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.card__who {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
}
.card__name {
  overflow: hidden;
  color: var(--text2);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.card__name--none {
  color: var(--text3);
}
.card__noaccess {
  color: var(--warn);
}
.card__comments {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  color: var(--text3);
}
</style>
