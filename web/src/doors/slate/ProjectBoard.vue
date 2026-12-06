<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResource } from '@/api/generated/prodmee'
import BoardColumnToggle from '@/shared/board/BoardColumnToggle.vue'
import { useCollapsedColumns } from '@/shared/board/useCollapsedColumns'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import ProjectCard from './ProjectCard.vue'
import { useSlateLabels } from './labels'

/*
 * The stage board (prototype viewBoard, 1683-1692; P2-01, D5): one column per stage with its dot,
 * label and count, "— Empty —" when empty; within a column the most recently moved card first
 * (P3 = A). Three ways to move a card, each emitting `move`:
 * - drag and drop (native, desktop: the prototype's onDragStart/onColDrop, 2143-2167);
 * - the keyboard: Space picks a focused card up, Left and Right choose a column, Space or Enter
 *   drops, Escape cancels; every step is announced (`announce`);
 * - the card's ⋯ menu (every device; the only one on a phone).
 * On a phone the columns scroll sideways and snap; the stage strip jumps to a column (P11 = A).
 *
 * CH-007 F2 (Pedram 2026-11-30; prototype L1351 "Archived / dropped", the ninth column): the last
 * column is Archived, collapsed by default to its count; expanding it loads its cards (the page
 * does, `toggleArchived`). A card dropped in asks first and is archived (`archive`); an archived
 * card dropped on a stage is restored there (`restore`). The keyboard and the ⋯ menu offer the
 * same, by the same rule: only a card whose `canArchive` is true (the API's archive and restore
 * rules: owners and admins of its company). Archived is never a stage: it is not in `stages`.
 *
 * CH-011 X7 (Pedram 2026-12-06): every column collapses to a narrow strip (the arrow in its header,
 * "Collapse"/"Expand"; its name vertical and its count), remembered per person in this browser.
 * Archived is collapsed by default; its open state is the page's (it loads the cards), stored in the
 * same list. A collapsed column is still a drop target, for a drag and for the keyboard.
 */
export interface ArchivedColumn {
  count: number
  open: boolean
  loading: boolean
  cards: ProjectResource[]
}
const ARCHIVED = 'archived'
const props = defineProps<{
  projects: ProjectResource[]
  stages: string[]
  canMove: boolean
  archived?: ArchivedColumn
}>()
// P2-02 half 2: a project shared read-only is not moved here (D8; P11: edit moves the stage).
const movable = (project: ProjectResource) => props.canMove && project.audience !== 'partner_read'
const emit = defineEmits<{
  move: [project: ProjectResource, stage: string]
  announce: [message: string]
  archive: [project: ProjectResource]
  restore: [project: ProjectResource, stage: string]
  toggleArchived: []
}>()
const { isCollapsed, toggle } = useCollapsedColumns('slate', [ARCHIVED])
const isArchived = (project: ProjectResource) => project.archivedAt !== null
// Where a card may go: a live card to another stage, or Archived when it may be archived; an
// archived card back onto any stage, when it may be restored.
function targetsOf(project: ProjectResource): string[] {
  if (isArchived(project)) return project.canArchive ? props.stages : []
  return props.archived && project.canArchive ? [...props.stages, ARCHIVED] : props.stages
}
const draggable = (project: ProjectResource) =>
  movable(project) && (!isArchived(project) || project.canArchive)
const fromOf = (project: ProjectResource) => (isArchived(project) ? ARCHIVED : project.stage)
function place(project: ProjectResource, target: string): void {
  if (target === fromOf(project)) return
  if (target === ARCHIVED) emit('archive', project)
  else if (isArchived(project)) emit('restore', project, target)
  else emit('move', project, target)
}
const allCards = () => [...props.projects, ...(props.archived?.cards ?? [])]
const stageLabel = (code: string) =>
  code === ARCHIVED ? t('slate.board.archived.title') : labels.stage(code)
const { t } = useI18n()
const labels = useSlateLabels()
const isPhone = useIsPhone()

const columns = computed(() =>
  props.stages.map((stage) => ({
    stage,
    cards: props.projects
      .filter((p) => p.stage === stage)
      .sort((a, b) =>
        a.stageChangedAt < b.stageChangedAt
          ? 1
          : a.stageChangedAt > b.stageChangedAt
            ? -1
            : a.id < b.id
              ? 1
              : -1,
      ),
  })),
)

// --- Drag and drop (desktop) --------------------------------------------------------------------
const dragging = ref<string | null>(null)
const over = ref<string | null>(null)

function dragStart(project: ProjectResource, event: DragEvent): void {
  if (!draggable(project) || isPhone.value) return
  dragging.value = project.id
  event.dataTransfer?.setData('text/plain', project.id)
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}
function dragOver(stage: string, event: DragEvent): void {
  if (!dragging.value) return
  const project = allCards().find((p) => p.id === dragging.value)
  // Not a drop target for this card (Archived without the right, or its own place).
  if (!project || !targetsOf(project).includes(stage)) return
  event.preventDefault()
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
  over.value = stage
}
function drop(stage: string, event: DragEvent): void {
  event.preventDefault()
  const project = allCards().find((p) => p.id === dragging.value)
  dragging.value = null
  over.value = null
  if (project && targetsOf(project).includes(stage)) place(project, stage)
}
function dragEnd(): void {
  dragging.value = null
  over.value = null
}

// --- Keyboard -------------------------------------------------------------------------------------
const picked = ref<{ id: string; from: string; target: string } | null>(null)
// Walk F7: a focused card shows the keys, unless the focus came from pressing it with a pointer.
const focused = ref<string | null>(null)
const pressed = ref<string | null>(null)
function focusIn(project: ProjectResource): void {
  focused.value = pressed.value === project.id ? null : project.id
  pressed.value = null
}
function hintFor(project: ProjectResource): string | undefined {
  if (!draggable(project) || focused.value !== project.id) return undefined
  return picked.value?.id === project.id ? t('slate.board.hint.picked') : t('slate.board.hint.idle')
}

function focusCard(id: string): void {
  void nextTick(() => {
    document.querySelector<HTMLElement>(`[data-project="${id}"] [data-test="card-link"]`)?.focus()
  })
}

function keydown(project: ProjectResource, event: KeyboardEvent): void {
  if (!draggable(project)) return
  const p = picked.value
  if (!p || p.id !== project.id) {
    if (event.key === ' ') {
      event.preventDefault()
      const from = fromOf(project)
      picked.value = { id: project.id, from, target: from }
      emit(
        'announce',
        t('slate.board.a11y.pickedUp', { title: project.title, stage: stageLabel(from) }),
      )
    }
    return
  }
  // The columns in order, Archived last: the card's own place and where it may go.
  const order = [...props.stages, ...(props.archived ? [ARCHIVED] : [])].filter(
    (c) => c === p.from || targetsOf(project).includes(c),
  )
  const index = order.indexOf(p.target)
  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
    event.preventDefault()
    const next = order[index + (event.key === 'ArrowRight' ? 1 : -1)]
    if (next) {
      p.target = next
      emit('announce', t('slate.board.a11y.over', { stage: stageLabel(next) }))
    }
  } else if (event.key === ' ' || event.key === 'Enter') {
    event.preventDefault()
    picked.value = null
    if (p.target === p.from) {
      emit('announce', t('slate.board.a11y.cancelled', { title: project.title }))
    } else {
      place(project, p.target)
      if (p.target !== ARCHIVED && !isArchived(project)) focusCard(project.id)
    }
  } else if (event.key === 'Escape' || event.key === 'Tab') {
    if (event.key === 'Escape') event.preventDefault()
    picked.value = null
    emit('announce', t('slate.board.a11y.cancelled', { title: project.title }))
  }
}

function menuMove(project: ProjectResource, stage: string): void {
  place(project, stage)
  if (stage !== ARCHIVED && !isArchived(project)) focusCard(project.id)
}

// --- Phone: jump to a column ----------------------------------------------------------------------
const board = ref<HTMLElement | null>(null)
function jump(stage: string): void {
  board.value
    ?.querySelector<HTMLElement>(`[data-column="${stage}"]`)
    ?.scrollIntoView({ behavior: 'smooth', inline: 'start', block: 'nearest' })
}
</script>

<template>
  <div class="board-wrap">
    <p id="board-instructions" class="visually-hidden">{{ t('slate.board.a11y.instructions') }}</p>
    <nav
      v-if="isPhone"
      class="strip"
      :aria-label="t('slate.board.stageStrip')"
      data-test="stage-strip"
    >
      <button
        v-for="col in columns"
        :key="col.stage"
        type="button"
        class="strip__item"
        :data-test="`strip-${col.stage}`"
        @click="jump(col.stage)"
      >
        <span class="dot" :class="`dot--${col.stage}`" aria-hidden="true" />
        {{ labels.stage(col.stage) }} · {{ col.cards.length }}
      </button>
      <button
        v-if="archived"
        type="button"
        class="strip__item"
        data-test="strip-archived"
        @click="jump(ARCHIVED)"
      >
        <span class="dot dot--archived" aria-hidden="true" />
        {{ t('slate.board.archived.title') }} · {{ archived.count }}
      </button>
    </nav>
    <!-- P2-02 half 2 (found by the co-production e2e): an empty board still scrolls sideways, so it
         takes focus itself (axe scrollable-region-focusable); with cards, the cards are focusable. -->
    <div
      ref="board"
      class="board"
      role="region"
      :aria-label="t('slate.board.region')"
      :tabindex="projects.length === 0 ? 0 : undefined"
      data-test="board"
    >
      <section
        v-for="col in columns"
        :key="col.stage"
        class="col"
        :class="{
          'col--target': over === col.stage || (picked && picked.target === col.stage),
          'col--collapsed': isCollapsed(col.stage),
        }"
        :data-column="col.stage"
        :data-test="`column-${col.stage}`"
        :aria-labelledby="`col-${col.stage}`"
        @dragover="dragOver(col.stage, $event)"
        @dragleave="over === col.stage && (over = null)"
        @drop="drop(col.stage, $event)"
      >
        <header class="col__head">
          <span class="col__pill" :class="`col__pill--${col.stage}`">
            <span class="dot" :class="`dot--${col.stage}`" aria-hidden="true" />
            <h2 :id="`col-${col.stage}`" class="col__title">{{ labels.stage(col.stage) }}</h2>
          </span>
          <span class="col__count" :data-test="`count-${col.stage}`">{{ col.cards.length }}</span>
          <BoardColumnToggle
            :collapsed="isCollapsed(col.stage)"
            :name="labels.stage(col.stage)"
            :controls="`column-body-${col.stage}`"
            :data-test="`collapse-${col.stage}`"
            @toggle="toggle(col.stage)"
          />
        </header>
        <div
          v-show="!isCollapsed(col.stage)"
          :id="`column-body-${col.stage}`"
          class="col__body"
          :data-test="`column-body-${col.stage}`"
        >
          <ul class="col__cards">
            <li
              v-for="project in col.cards"
              :key="project.id"
              :class="{ dragging: dragging === project.id }"
            >
              <ProjectCard
                :project="project"
                :stages="targetsOf(project)"
                :can-move="movable(project)"
                :draggable="draggable(project) && !isPhone"
                :picked="picked?.id === project.id"
                :hint="hintFor(project)"
                @move="menuMove(project, $event)"
                @dragstart="dragStart(project, $event)"
                @dragend="dragEnd"
                @keydown="keydown(project, $event)"
                @focus="focusIn(project)"
                @pointerdown="pressed = project.id"
                @blur="focused === project.id && (focused = null)"
              />
            </li>
          </ul>
          <p v-if="col.cards.length === 0" class="col__empty">
            {{ t('slate.board.emptyColumn') }}
          </p>
        </div>
      </section>
      <section
        v-if="archived"
        class="col col--archived"
        :class="{
          'col--collapsed': !archived.open,
          'col--target': over === ARCHIVED || (picked && picked.target === ARCHIVED),
        }"
        :data-column="ARCHIVED"
        data-test="column-archived"
        aria-labelledby="col-archived"
        @dragover="dragOver(ARCHIVED, $event)"
        @dragleave="over === ARCHIVED && (over = null)"
        @drop="drop(ARCHIVED, $event)"
      >
        <header class="col__head">
          <span class="col__pill col__pill--archived">
            <span class="dot dot--archived" aria-hidden="true" />
            <h2 id="col-archived" class="col__title">{{ t('slate.board.archived.title') }}</h2>
          </span>
          <span class="col__count" data-test="count-archived">{{ archived.count }}</span>
          <BoardColumnToggle
            :collapsed="!archived.open"
            :name="t('slate.board.archived.title')"
            controls="col-archived-body"
            data-test="archived-toggle"
            @toggle="emit('toggleArchived')"
          />
        </header>
        <div
          v-show="archived.open"
          id="col-archived-body"
          class="col__body"
          data-test="column-body-archived"
        >
          <p v-if="archived.loading" class="col__empty">{{ t('slate.board.archived.loading') }}</p>
          <template v-else>
            <ul class="col__cards">
              <li
                v-for="project in archived.cards"
                :key="project.id"
                :class="{ dragging: dragging === project.id }"
              >
                <ProjectCard
                  :project="project"
                  :stages="targetsOf(project)"
                  :can-move="draggable(project)"
                  :draggable="draggable(project) && !isPhone"
                  :picked="picked?.id === project.id"
                  :hint="hintFor(project)"
                  @move="menuMove(project, $event)"
                  @dragstart="dragStart(project, $event)"
                  @dragend="dragEnd"
                  @keydown="keydown(project, $event)"
                  @focus="focusIn(project)"
                  @pointerdown="pressed = project.id"
                  @blur="focused === project.id && (focused = null)"
                />
              </li>
            </ul>
            <p v-if="archived.cards.length === 0" class="col__empty">
              {{ t('slate.board.emptyColumn') }}
            </p>
          </template>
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
/*
 * Walk F1, F2: the board takes the rest of the viewport; columns stretch to the bottom, and a long
 * column scrolls inside itself under its header. CH-001 part 3 (option A, Pedram): each column is
 * at least --board-col-w (256px) and grows when there is room (flex 1 0 256px is
 * minmax(256px, 1fr)); gap 20. When eight do not fit, the board scrolls sideways inside its own
 * box, its scrollbar at the bottom of the viewport; the page never does. No box around a column;
 * the whole column stays a drop target for its full height.
 */
.board {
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
  gap: var(--sp-4);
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
  flex: none;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
/* The stage as a pill: a 6px dot, the stage's name in sentence case, its tone at 15 %. */
.col__pill {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
  padding: var(--sp-1) var(--sp-3);
  border-radius: var(--r-pill);
}
.col__title {
  overflow: hidden;
  margin: 0;
  color: inherit;
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.col__pill--idea {
  background: var(--stage-idea-tint);
  color: var(--stage-idea-text);
}
.col__pill--development {
  background: var(--stage-development-tint);
  color: var(--stage-development-text);
}
.col__pill--packaging {
  background: var(--stage-packaging-tint);
  color: var(--stage-packaging-text);
}
.col__pill--financing {
  background: var(--stage-financing-tint);
  color: var(--stage-financing-text);
}
.col__pill--preproduction {
  background: var(--stage-preproduction-tint);
  color: var(--stage-preproduction-text);
}
.col__pill--production {
  background: var(--stage-production-tint);
  color: var(--stage-production-text);
}
.col__pill--postproduction {
  background: var(--stage-postproduction-tint);
  color: var(--stage-postproduction-text);
}
.col__pill--delivered {
  background: var(--stage-delivered-tint);
  color: var(--stage-delivered-text);
}
.col__pill--archived {
  background: var(--status-neutral-glow);
  color: var(--status-neutral);
}
/*
 * CH-007 F2, CH-011 X7: a collapsed column is a narrow strip, still a drop target for its full
 * height: the arrow, then the stage's pill written vertically, then the count.
 */
.col--collapsed {
  flex: 0 0 var(--board-col-collapsed-w);
  align-items: center;
  min-width: var(--board-col-collapsed-w);
  padding: var(--sp-2) 0;
  background: var(--card);
}
.col--collapsed .col__head {
  flex-direction: column;
  gap: var(--sp-3);
}
.col--collapsed .col__head > :last-child {
  order: -1;
}
.col--collapsed .col__pill {
  padding: var(--sp-3) var(--sp-1);
  writing-mode: vertical-rl;
}
.col__count {
  flex: none;
  margin-left: auto;
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.col--collapsed .col__count {
  margin-left: 0;
}
.col__body {
  display: grid;
  flex: 1;
  align-content: start;
  gap: var(--sp-3);
  min-height: 0;
  overflow-y: auto;
  /*
   * Room for a card's focus ring inside the scrolling area. CH-001 part 4: only the vertical margin
   * is negative; since the column has no box, a negative side margin pushed the last column's body
   * 4px past the board (a sideways scroll at 1920 on Sales).
   */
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
/* An empty column keeps its placeholder, as a dashed area. */
.col__empty {
  margin: 0;
  padding: var(--sp-6) 0;
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-lg);
  color: var(--text3);
  font-size: var(--fs-xs);
  text-align: center;
}
.dragging {
  opacity: var(--dragging-opacity);
}
.dot {
  width: var(--stage-dot);
  height: var(--stage-dot);
  flex: none;
  border-radius: var(--r-round);
}
.dot--idea {
  background: var(--stage-idea);
}
.dot--development {
  background: var(--stage-development);
}
.dot--packaging {
  background: var(--stage-packaging);
}
.dot--financing {
  background: var(--stage-financing);
}
.dot--preproduction {
  background: var(--stage-preproduction);
}
.dot--production {
  background: var(--stage-production);
}
.dot--postproduction {
  background: var(--stage-postproduction);
}
.dot--delivered {
  background: var(--stage-delivered);
}
.dot--archived {
  background: var(--status-neutral);
}
.strip {
  display: flex;
  gap: var(--sp-2);
  overflow-x: auto;
}
.strip__item {
  display: flex;
  flex: none;
  align-items: center;
  gap: var(--sp-2);
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card);
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
}
@media (max-width: 760px) {
  .col:not(.col--collapsed) {
    flex: 0 0 var(--board-col-w-phone);
    min-width: var(--board-col-w-phone);
  }
}
</style>
