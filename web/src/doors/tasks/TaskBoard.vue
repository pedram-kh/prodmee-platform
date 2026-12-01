<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { TaskResource } from '@/api/generated/prodmee'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import TaskCard from './TaskCard.vue'
import { STATUSES } from './tasks'

/*
 * The tasks board (CH-010 T2): a column per status (the four fixed ones). Three ways to move a card,
 * as the project board (ProjectBoard.vue): drag and drop on desktop; the keyboard (Space picks up,
 * ←/→ choose, Space or Enter drop, Escape cancels, each step announced); the card's ⋯ menu (the only
 * way on a phone). Inside a column cards are sorted (not done, due date, priority, title; P11 = A),
 * so a drag changes the status only. T3b: a title typed at the top of a column adds a task there.
 * On a phone, a status strip jumps to a column, as the project board's stage strip.
 */
const props = defineProps<{ tasks: TaskResource[]; adding: boolean }>()
const emit = defineEmits<{
  move: [task: TaskResource, status: string]
  open: [task: TaskResource]
  quickAdd: [status: string, title: string]
  announce: [message: string]
}>()
const { t } = useI18n()
const isPhone = useIsPhone()
const label = (s: string) => t(`tasks.status.${s}`)

const columns = computed(() =>
  STATUSES.map((status) => ({ status, cards: props.tasks.filter((x) => x.status === status) })),
)

// --- Quick add ------------------------------------------------------------------------------------
const drafts = ref<Record<string, string>>({})
function add(status: string): void {
  const title = (drafts.value[status] ?? '').trim()
  if (!title || props.adding) return
  emit('quickAdd', status, title)
  drafts.value[status] = ''
}

// --- Drag and drop (desktop) --------------------------------------------------------------------
const dragging = ref<string | null>(null)
const over = ref<string | null>(null)
function dragStart(task: TaskResource, event: DragEvent): void {
  if (!task.can.move || isPhone.value) return
  dragging.value = task.id
  event.dataTransfer?.setData('text/plain', task.id)
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}
function dragOver(status: string, event: DragEvent): void {
  if (!dragging.value) return
  const task = props.tasks.find((x) => x.id === dragging.value)
  if (!task || task.status === status) return
  event.preventDefault()
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
  over.value = status
}
function drop(status: string, event: DragEvent): void {
  event.preventDefault()
  const task = props.tasks.find((x) => x.id === dragging.value)
  dragging.value = null
  over.value = null
  if (task && task.status !== status) emit('move', task, status)
}
function dragEnd(): void {
  dragging.value = null
  over.value = null
}

// --- Keyboard -------------------------------------------------------------------------------------
const picked = ref<{ id: string; from: string; target: string } | null>(null)
const focused = ref<string | null>(null)
const pressed = ref<string | null>(null)
function focusIn(task: TaskResource): void {
  focused.value = pressed.value === task.id ? null : task.id
  pressed.value = null
}
function hintFor(task: TaskResource): string | undefined {
  // The keyboard hint is for keyboards: none on a phone (its way to move is the ⋯ menu).
  if (!task.can.move || isPhone.value || focused.value !== task.id) return undefined
  return picked.value?.id === task.id ? t('tasks.board.hint.picked') : t('tasks.board.hint.idle')
}
function focusCard(id: string): void {
  void nextTick(() => {
    document.querySelector<HTMLElement>(`[data-task="${id}"] [data-test="task-open"]`)?.focus()
  })
}
function keydown(task: TaskResource, event: KeyboardEvent): void {
  if (!task.can.move) return
  const p = picked.value
  if (!p || p.id !== task.id) {
    if (event.key === ' ') {
      event.preventDefault()
      picked.value = { id: task.id, from: task.status, target: task.status }
      emit(
        'announce',
        t('tasks.board.a11y.pickedUp', { title: task.title, status: label(task.status) }),
      )
    }
    return
  }
  const index = STATUSES.indexOf(p.target as (typeof STATUSES)[number])
  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
    event.preventDefault()
    const next = STATUSES[index + (event.key === 'ArrowRight' ? 1 : -1)]
    if (next) {
      p.target = next
      emit('announce', t('tasks.board.a11y.over', { status: label(next) }))
    }
  } else if (event.key === ' ' || event.key === 'Enter') {
    event.preventDefault()
    picked.value = null
    if (p.target === p.from)
      emit('announce', t('tasks.board.a11y.cancelled', { title: task.title }))
    else {
      emit('move', task, p.target)
      focusCard(task.id)
    }
  } else if (event.key === 'Escape' || event.key === 'Tab') {
    if (event.key === 'Escape') event.preventDefault()
    picked.value = null
    emit('announce', t('tasks.board.a11y.cancelled', { title: task.title }))
  }
}
function menuMove(task: TaskResource, status: string): void {
  emit('move', task, status)
  focusCard(task.id)
}

// --- Phone: jump to a column ----------------------------------------------------------------------
const board = ref<HTMLElement | null>(null)
function jump(status: string): void {
  board.value
    ?.querySelector<HTMLElement>(`[data-column="${status}"]`)
    ?.scrollIntoView({ behavior: 'smooth', inline: 'start', block: 'nearest' })
}
</script>

<template>
  <div class="board-wrap">
    <p id="tasks-board-instructions" class="visually-hidden">
      {{ t('tasks.board.a11y.instructions') }}
    </p>
    <nav v-if="isPhone" class="strip" :aria-label="t('tasks.board.strip')" data-test="task-strip">
      <button
        v-for="col in columns"
        :key="col.status"
        type="button"
        class="strip__item"
        :data-test="`task-strip-${col.status}`"
        @click="jump(col.status)"
      >
        {{ label(col.status) }} · {{ col.cards.length }}
      </button>
    </nav>
    <div
      ref="board"
      class="board"
      role="region"
      :aria-label="t('tasks.board.region')"
      data-test="task-board"
    >
      <section
        v-for="col in columns"
        :key="col.status"
        class="col"
        :class="{ 'col--target': over === col.status || (picked && picked.target === col.status) }"
        :data-column="col.status"
        :data-test="`task-column-${col.status}`"
        :aria-labelledby="`task-col-${col.status}`"
        @dragover="dragOver(col.status, $event)"
        @dragleave="over === col.status && (over = null)"
        @drop="drop(col.status, $event)"
      >
        <header class="col__head">
          <h2
            :id="`task-col-${col.status}`"
            class="col__title"
            :class="`col__title--${col.status}`"
          >
            {{ label(col.status) }}
          </h2>
          <span class="col__count" :data-test="`task-count-${col.status}`">{{
            col.cards.length
          }}</span>
        </header>
        <form class="col__add" @submit.prevent="add(col.status)">
          <label class="visually-hidden" :for="`task-add-${col.status}`">{{
            t('tasks.quickAdd.label', { status: label(col.status) })
          }}</label>
          <input
            :id="`task-add-${col.status}`"
            v-model="drafts[col.status]"
            class="col__input"
            maxlength="200"
            :placeholder="t('tasks.quickAdd.placeholder')"
            :data-test="`task-add-${col.status}`"
          />
        </form>
        <div class="col__body" :data-test="`task-column-body-${col.status}`">
          <ul class="col__cards">
            <li
              v-for="task in col.cards"
              :key="task.id"
              :class="{ dragging: dragging === task.id }"
            >
              <TaskCard
                :task="task"
                :draggable="task.can.move && !isPhone"
                :picked="picked?.id === task.id"
                :hint="hintFor(task)"
                @open="emit('open', task)"
                @move="menuMove(task, $event)"
                @dragstart="dragStart(task, $event)"
                @dragend="dragEnd"
                @keydown="keydown(task, $event)"
                @focus="focusIn(task)"
                @pointerdown="pressed = task.id"
                @blur="focused === task.id && (focused = null)"
              />
            </li>
          </ul>
          <p v-if="col.cards.length === 0" class="col__empty">{{ t('tasks.board.emptyColumn') }}</p>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.board-wrap {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-3);
  min-width: 0;
  min-height: 0;
}
.board {
  /* The containing block of the columns' visually hidden labels: without it they escape the
     scroller and widen the page on a phone (the layout viewport grew to 1030px). */
  position: relative;
  display: flex;
  flex: 1;
  gap: var(--sp-6);
  min-height: 0;
  overflow: auto hidden;
  padding-bottom: var(--sp-3);
  scroll-snap-type: x mandatory;
}
.col {
  display: flex;
  flex: 1 0 var(--board-col-w);
  flex-direction: column;
  gap: var(--sp-3);
  min-width: var(--board-col-w);
  min-height: 0;
  border-radius: var(--r-lg);
  scroll-snap-align: start;
  transition:
    background var(--t-fast),
    box-shadow var(--t-fast);
}
.col--target {
  background: var(--red-glow);
  box-shadow: var(--ring-1) var(--red);
}
.col__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.col__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
.col__count {
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.col__input {
  width: 100%;
  min-height: var(--control-h);
  padding: 0 var(--sp-3);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r);
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: var(--fs-sm);
}
.col__input::placeholder {
  color: var(--text3);
}
.col__input:focus-visible {
  border-style: solid;
  outline: none;
  box-shadow: var(--focus-ring);
}
.col__body {
  display: grid;
  flex: 1;
  align-content: start;
  gap: var(--sp-3);
  min-height: 0;
  overflow-y: auto;
  padding: var(--sp-1);
  margin: calc(var(--sp-1) * -1) 0;
}
.col__cards {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.dragging {
  opacity: 0.5;
}
.col__empty {
  margin: 0;
  padding: var(--sp-6) 0;
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-md);
  color: var(--text3);
  font-size: var(--fs-sm);
  text-align: center;
}
.strip {
  display: flex;
  gap: var(--sp-2);
  overflow-x: auto;
  scrollbar-width: none;
}
.strip__item {
  flex: none;
  padding: var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
  white-space: nowrap;
  cursor: pointer;
}
.strip__item:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
@media (max-width: 760px) {
  .col {
    flex-basis: 85vw;
    min-width: 85vw;
  }
}
</style>
