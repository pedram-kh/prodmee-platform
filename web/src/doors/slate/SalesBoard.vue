<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { PitchResource } from '@/api/generated/prodmee'
import { PmSelect } from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'

/*
 * The sales pipeline (prototype 1867–1994, 2168–2174; P2-04, QA12): one column per status, newest
 * contact first. Three ways to move a pitch, as on the stage board (P2-01): drag and drop on the
 * desktop; the keyboard (Space picks a card up, Left and Right choose, Space or Enter drops, Escape
 * cancels, each step announced); and the status menu on every card (every device).
 */
const props = defineProps<{ pitches: PitchResource[]; statuses: string[] }>()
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
  over.value = status
}
function drop(status: string, event: DragEvent): void {
  event.preventDefault()
  const pitch = props.pitches.find((p) => p.id === dragging.value)
  dragging.value = null
  over.value = null
  if (pitch && pitch.status !== status) emit('move', pitch, status)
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
  <div class="sales-board" data-test="sales-board">
    <section
      v-for="col in columns"
      :key="col.status"
      class="sales-col"
      :class="{
        'sales-col--over': over === col.status || picked?.target === col.status,
      }"
      :data-status="col.status"
      :data-test="`sales-col-${col.status}`"
      @dragover="dragOver(col.status, $event)"
      @dragleave="over = null"
      @drop="drop(col.status, $event)"
    >
      <h2 class="sales-col__head">
        <span :class="`sales-dot sales-dot--${col.status}`" aria-hidden="true" />
        {{ t(`sales.status.${col.status}`) }}
        <span class="sales-col__count">{{ col.cards.length }}</span>
      </h2>
      <p v-if="col.cards.length === 0" class="sales-col__empty">{{ t('sales.empty') }}</p>
      <ul class="sales-col__cards">
        <li
          v-for="pitch in col.cards"
          :key="pitch.id"
          class="pitch-card"
          :class="{ 'pitch-card--picked': picked?.id === pitch.id }"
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
    </section>
  </div>
</template>

<style scoped>
.sales-board {
  display: grid;
  grid-auto-columns: minmax(var(--board-col-min), 1fr);
  grid-auto-flow: column;
  gap: var(--sp-4);
  overflow-x: auto;
  padding-bottom: var(--sp-3);
}
.sales-col {
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  min-width: 0;
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.sales-col--over {
  border-color: var(--red-line);
}
.sales-col__head {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text2);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.sales-col__count {
  margin-left: auto;
}
.sales-col__empty {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.sales-col__cards {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.sales-dot {
  width: var(--sp-2);
  height: var(--sp-2);
  border-radius: var(--r-round);
  background: var(--text3);
}
.sales-dot--sent {
  background: var(--info);
}
.sales-dot--in_review {
  background: var(--warn);
}
.sales-dot--negotiation {
  background: var(--red);
}
.sales-dot--closed {
  background: var(--ok);
}
.pitch-card {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.pitch-card--picked {
  border-color: var(--red);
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
  font-weight: var(--fw-bold);
  overflow-wrap: anywhere;
}
.pitch-card__buyer {
  color: var(--text2);
  font-size: var(--fs-sm);
}
.pitch-card__meta,
.pitch-card__next {
  color: var(--text3);
  font-size: var(--fs-xs);
  overflow-wrap: anywhere;
}
@media (max-width: 760px) {
  .sales-board {
    grid-auto-columns: var(--board-col-w-phone);
    scroll-snap-type: x mandatory;
  }
  .sales-col {
    scroll-snap-align: start;
  }
}
</style>
