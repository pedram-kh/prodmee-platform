<script setup lang="ts">
import { computed } from 'vue'
import { MessageSquare } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { TaskResource } from '@/api/generated/prodmee'
import { PmAvatar } from '@/shared/design-system'
import { dueLabel } from './tasks'

/*
 * A task card (CH-010 T2; prototype tkCard2, L1859–L1875): the priority dot, the title (struck when
 * done), the due label (overdue in danger, today in warning), the project, the people's avatars (up
 * to three and "+n", CH-011 X3; one who no longer sees the project is marked, K2), the comment count.
 * CH-011 X1 (Pedram 2026-12-06): the whole card opens the task; there is no ⋯ menu (a status moves by
 * drag, the keyboard or the dialog). The title stays the card's one focusable control, so the
 * keyboard reaches it and its Enter opens the card (the click bubbles to the card).
 */
const SHOWN = 3
const props = defineProps<{
  task: TaskResource
  draggable: boolean
  picked: boolean
  hint?: string
}>()
const emit = defineEmits<{
  open: []
  dragstart: [event: DragEvent]
  dragend: []
  keydown: [event: KeyboardEvent]
  focus: [event: FocusEvent]
  blur: []
}>()
const { t } = useI18n()

const due = computed(() => dueLabel(props.task, t))
const dueTone = computed(() => {
  if (props.task.status === 'done' || !props.task.dueOn) return ''
  if (props.task.overdue) return 'card__due--over'
  return due.value === t('tasks.due.today') ? 'card__due--today' : ''
})
const people = computed(() => props.task.assignees.slice(0, SHOWN))
const extra = computed(() => Math.max(0, props.task.assignees.length - SHOWN))
const names = computed(() => props.task.assignees.map((p) => p.name).join(', '))
const lost = computed(() => props.task.assignees.filter((p) => !p.hasAccess))
const personTitle = (p: TaskResource['assignees'][number]) =>
  p.hasAccess ? p.name : t('tasks.card.noAccessName', { name: p.name })
</script>

<template>
  <article
    class="card"
    :class="{ 'card--done': task.status === 'done', 'card--picked': picked }"
    :data-task="task.id"
    :data-test="`task-${task.id}`"
    :draggable="draggable"
    @click="emit('open')"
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
        @keydown="emit('keydown', $event)"
        @focus="emit('focus', $event)"
        @blur="emit('blur')"
      >
        <span class="visually-hidden">{{ t(`tasks.priority.${task.priority}`) }}: </span
        >{{ task.title }}
      </button>
    </div>
    <p v-if="hint" :id="`hint-${task.id}`" class="card__hint" data-test="task-hint">{{ hint }}</p>
    <div class="card__meta">
      <span v-if="due" class="card__due" :class="dueTone" data-test="task-due">{{ due }}</span>
      <span v-if="task.project" class="card__project" data-test="task-project">{{
        task.project.title
      }}</span>
    </div>
    <div class="card__foot">
      <span v-if="task.assignees.length" class="card__who" data-test="task-people">
        <span class="visually-hidden">{{ t('tasks.card.assignees', { names }) }}</span>
        <span class="card__stack" aria-hidden="true">
          <span
            v-for="p in people"
            :key="p.id"
            class="card__face"
            :class="{ 'card__face--lost': !p.hasAccess }"
            :title="personTitle(p)"
            data-test="task-face"
          >
            <PmAvatar :name="p.name" :src="p.photo?.sm ?? null" size="sm" />
          </span>
          <span v-if="extra" class="card__more" :title="names" data-test="task-more">{{
            t('tasks.card.more', { n: extra })
          }}</span>
        </span>
        <span v-if="task.assignees.length === 1" class="card__name" aria-hidden="true">{{
          task.assignees[0]?.name
        }}</span>
        <span v-if="lost.length" class="card__noaccess" data-test="task-noaccess">{{
          lost.length === 1 && task.assignees.length === 1
            ? t('tasks.card.noAccess')
            : t('tasks.card.noAccessName', { name: lost.map((p) => p.name).join(', ') })
        }}</span>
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
  cursor: pointer;
  transition: border-color var(--t-fast);
}
.card:hover {
  border-color: var(--border2);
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
.card__stack {
  display: inline-flex;
  align-items: center;
}
.card__face {
  display: inline-flex;
  border-radius: var(--r-pill);
  box-shadow: var(--ring-2) var(--card);
}
.card__stack > * + * {
  margin-left: calc(var(--sp-1) * -1);
}
.card__face--lost {
  opacity: 0.55;
  box-shadow: var(--ring-2) var(--warn);
}
.card__more {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--avatar-sm);
  height: var(--avatar-sm);
  padding: 0 var(--sp-1);
  border-radius: var(--r-pill);
  background: var(--card2);
  box-shadow: var(--ring-2) var(--card);
  color: var(--text2);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-semibold);
}
.card__comments {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  color: var(--text3);
}
</style>
