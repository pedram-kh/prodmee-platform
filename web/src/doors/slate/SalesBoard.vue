<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { PitchResource } from '@/api/generated/prodmee'
import { PmSelect, statusEntry } from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'

/*
 * The sales pipeline (prototype 1867–1994, 2168–2174; P2-04, QA12): one column per status, newest
 * contact first. Three ways to move a pitch, as on the stage board (P2-01): drag and drop on the
 * desktop; the keyboard (Space picks a card up, Left and Right choose, Space or Enter drops, Escape
 * cancels, each step announced); and the status menu on every card (every device).
 * Walk F1, F2: the six columns always show ("— Empty —" until a card arrives) and the board is laid
 * out as the stage board: it fills the rest of the viewport, columns share the width (never below
 * --board-col-w, then the board scrolls sideways), reach the bottom and scroll inside themselves.
 * On a phone the columns snap and a strip jumps to a status, as on the stage board.
 */
const props = defineProps<{ pitches: PitchResource[]; statuses: string[] }>()
/** CH-001 part 4: a status's tone, from the one status table. */
const toneOf = (status: string) => statusEntry(`pitch.${status}`)?.tone ?? 'neutral'
const emit = defineEmits<{
  move: [pitch: PitchResource, status: string]
  open: [pitch: PitchResource]
  announce: [message: string]
}>()
const { t, locale } = useI18n()
const isPhone = useIsPhone()

const columns = computed(() =>
  props.statuses.map((status) => ({
    status,
    cards: props.pitches.filter((p) => p.status === status),
  })),
)
const statusOptions = computed(() =>
  props.statuses.map((s) => ({ value: s, label: t(`sales.status.${s}`) })),
)
const date = (iso: string | null) =>
  iso ? new Date(`${iso}T00:00:00`).toLocaleDateString(locale.value) : ''

const dragging = ref<string | null>(null)
const over = ref<string | null>(null)
function dragStart(pitch: PitchResource, event: DragEvent): void {
  if (isPhone.value) return
  dragging.value = pitch.id
  event.dataTransfer?.setData('text/plain', pitch.id)
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}
function dragOver(status: string, event: DragEvent): void {
  if (!dragging.value) return
  event.preventDefault()
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
  over.value = status
}
function drop(status: string, event: DragEvent): void {
  event.preventDefault()
  const pitch = props.pitches.find((p) => p.id === dragging.value)
  dragging.value = null
  over.value = null
  if (pitch && pitch.status !== status) emit('move', pitch, status)
}

const board = ref<HTMLElement | null>(null)
function jump(status: string): void {
  board.value
    ?.querySelector<HTMLElement>(`[data-status="${status}"]`)
    ?.scrollIntoView({ behavior: 'smooth', inline: 'start', block: 'nearest' })
}

const picked = ref<{ id: string; from: string; target: string } | null>(null)
function focusCard(id: string): void {
  void nextTick(() =>
    document.querySelector<HTMLElement>(`[data-pitch="${id}"] [data-test="pitch-open"]`)?.focus(),
  )
}
function keydown(pitch: PitchResource, event: KeyboardEvent): void {
  const p = picked.value
  if (!p || p.id !== pitch.id) {
    if (event.key === ' ') {
      event.preventDefault()
      picked.value = { id: pitch.id, from: pitch.status, target: pitch.status }
      emit('announce', t('sales.a11y.pickedUp', { title: pitch.project.title }))
    }
    return
  }
  const index = props.statuses.indexOf(p.target)
  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
    event.preventDefault()
    const next = props.statuses[index + (event.key === 'ArrowRight' ? 1 : -1)]
    if (next) {
      p.target = next
      emit('announce', t('sales.a11y.over', { status: t(`sales.status.${next}`) }))
    }
  } else if (event.key === ' ' || event.key === 'Enter') {
    event.preventDefault()
    picked.value = null
    if (p.target !== p.from) {
      emit('move', pitch, p.target)
      focusCard(pitch.id)
    }
  } else if (event.key === 'Escape') {
    event.preventDefault()
    picked.value = null
    emit('announce', t('sales.a11y.cancelled'))
  }
}
</script>

<template>
  <div class="board-wrap">
    <nav v-if="isPhone" class="strip" :aria-label="t('sales.strip')" data-test="sales-strip">
      <button
        v-for="col in columns"
        :key="col.status"
        type="button"
        class="strip__item"
        :data-test="`sales-strip-${col.status}`"
        @click="jump(col.status)"
      >
        <span class="dot" :class="`dot--${toneOf(col.status)}`" aria-hidden="true" />
        {{ t(`sales.status.${col.status}`) }} · {{ col.cards.length }}
      </button>
    </nav>
    <!-- As the stage board: an empty board still scrolls sideways, so it takes focus itself. -->
    <div
      ref="board"
      class="board"
      role="region"
      :aria-label="t('sales.region')"
      :tabindex="pitches.length === 0 ? 0 : undefined"
      data-test="sales-board"
    >
      <section
        v-for="col in columns"
        :key="col.status"
        class="col"
        :class="{ 'col--target': over === col.status || picked?.target === col.status }"
        :data-status="col.status"
        :data-test="`sales-col-${col.status}`"
        :aria-labelledby="`sales-col-${col.status}`"
        @dragover="dragOver(col.status, $event)"
        @dragleave="over === col.status && (over = null)"
        @drop="drop(col.status, $event)"
      >
        <header class="col__head">
          <span class="col__pill" :class="`col__pill--${toneOf(col.status)}`">
            <span class="dot" aria-hidden="true" />
            <h2 :id="`sales-col-${col.status}`" class="col__title">
              {{ t(`sales.status.${col.status}`) }}
            </h2>
          </span>
          <span class="col__count">{{ col.cards.length }}</span>
        </header>
        <div
          class="col__body"
          :class="{ 'col__body--empty': col.cards.length === 0 }"
          :data-test="`sales-col-body-${col.status}`"
        >
          <ul class="col__cards">
            <li
              v-for="pitch in col.cards"
              :key="pitch.id"
              class="pitch-card"
              :class="{
                'pitch-card--picked': picked?.id === pitch.id,
                'pitch-card--dragging': dragging === pitch.id,
              }"
              :data-pitch="pitch.id"
              data-test="pitch-card"
              :draggable="!isPhone"
              @dragstart="dragStart(pitch, $event)"
              @dragend="dragging = null"
            >
              <button
                type="button"
                class="pitch-card__open"
                data-test="pitch-open"
                :aria-describedby="`pitch-hint-${pitch.id}`"
                @click="emit('open', pitch)"
                @keydown="keydown(pitch, $event)"
              >
                <span class="pitch-card__title">{{ pitch.project.title }}</span>
                <span class="pitch-card__buyer">{{ pitch.buyer.platform }}</span>
                <span v-if="pitch.lastContactOn" class="pitch-card__meta">
                  {{ t('sales.lastContact', { date: date(pitch.lastContactOn) }) }}
                </span>
                <span v-if="pitch.nextStep" class="pitch-card__next">{{ pitch.nextStep }}</span>
              </button>
              <span :id="`pitch-hint-${pitch.id}`" class="visually-hidden">{{
                t('sales.a11y.hint')
              }}</span>
              <PmSelect
                size="sm"
                :options="statusOptions"
                :model-value="pitch.status"
                :aria-label="t('sales.moveTo', { title: pitch.project.title })"
                data-test="pitch-status"
                @update:model-value="(s: string) => s !== pitch.status && emit('move', pitch, s)"
              />
            </li>
          </ul>
          <p v-if="col.cards.length === 0" class="col__empty" data-test="sales-col-empty">
            {{ t('sales.empty') }}
          </p>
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
 * Walk F2: the stage board's layout (ProjectBoard.vue, P2-01 walk F1, F2). CH-001 part 3: the same
 * width rule (option A: at least --sales-col-w, 248 so six fit at 1920 (part 4), growing, gap 20; sideways
 * scrolling inside the board when they do not fit), no box around a column, the status as a pill,
 * and each pitch in the project card's frame (surface, 1px border, radius 10, a 2px accent line).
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
  flex: 1 0 var(--sales-col-w);
  flex-direction: column;
  gap: var(--sp-4);
  min-width: var(--sales-col-w);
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
/* The status as a pill: a 6px dot, the word, its tone at 15 %, the tone from the status table. */
.col__pill {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
  padding: var(--sp-1) var(--sp-3);
  border-radius: var(--r-pill);
  background: var(--status-neutral-glow);
  color: var(--status-neutral);
}
.col__pill--info {
  background: var(--info-glow);
  color: var(--info-text);
}
.col__pill--warning {
  background: var(--warn-glow);
  color: var(--warn);
}
.col__pill--accent {
  background: var(--red-glow2);
  color: var(--red-text);
}
.col__pill--success {
  background: var(--ok-glow);
  color: var(--ok);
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
.col__count {
  flex: none;
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.col__body {
  display: grid;
  flex: 1;
  align-content: start;
  gap: var(--sp-3);
  position: relative; /* holds the cards' visually hidden hints, so they never grow the page */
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
/* An empty column never scrolls (a short phone board): nothing in it to reach with the keyboard. */
.col__body--empty {
  overflow: hidden;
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
.dot {
  width: var(--stage-dot);
  height: var(--stage-dot);
  flex: none;
  border-radius: var(--r-round);
  background: currentcolor;
}
.dot--neutral {
  background: var(--status-neutral);
}
.dot--info {
  background: var(--info);
}
.dot--warning {
  background: var(--warn);
}
.dot--accent {
  background: var(--red);
}
.dot--success {
  background: var(--ok);
}
/* The project card's frame; every field in today's order (title, buyer, last contact, next step, status). */
.pitch-card {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-top-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
  transition: border-color var(--t-fast);
}
.pitch-card:hover {
  border-color: var(--border2);
  border-top-color: var(--red);
}
.pitch-card--picked,
.pitch-card--picked:hover {
  border-color: var(--red);
  box-shadow: var(--ring-1) var(--red);
}
.pitch-card--dragging {
  opacity: var(--dragging-opacity);
}
.pitch-card__open {
  display: grid;
  gap: var(--sp-1);
  padding: 0;
  border: 0;
  background: none;
  color: var(--text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.pitch-card__open:focus-visible {
  border-radius: var(--r-sm);
  outline: none;
  box-shadow: var(--focus-ring);
}
.pitch-card__title {
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
  overflow-wrap: anywhere;
}
.pitch-card__buyer {
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.pitch-card__meta,
.pitch-card__next {
  color: var(--text2);
  font-size: var(--fs-xs);
  overflow-wrap: anywhere;
}
.strip {
  display: flex;
  flex: none;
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
  .col {
    flex: 0 0 var(--board-col-w-phone);
    min-width: var(--board-col-w-phone);
  }
}
</style>
