<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { EventResource, TaskResource } from '@/api/generated/prodmee'
import { byStart, covers, useZone } from './calendar'
import { monthGrid, parts, type Day } from './dates'
import EventChip from './EventChip.vue'
import TaskDue from './TaskDue.vue'

/*
 * The month (CH-010 T5a; prototype L1991, the producer's month grid): six weeks, Monday first; each
 * day its number (a button that adds an event that day, T5b), at most three events and "+ n more"
 * (the day view), the tasks layer's due dates. Drop an event on a day to move it there.
 * CH-011 X4 (Pedram 2026-12-06): a click anywhere in the day cell adds an event that day; a click on
 * an event, a task or "+ n more" in it still does what it did. The number stays the keyboard's way.
 */
const props = defineProps<{
  anchor: Day
  today: Day
  events: EventResource[]
  tasks: TaskResource[]
}>()
const emit = defineEmits<{
  add: [day: Day]
  open: [event: EventResource]
  more: [day: Day]
  move: [id: string, day: Day, minutes: number | null]
}>()
const { t, locale } = useI18n()
const zone = useZone()
const MAX = 3

const month = computed(() => parts(props.anchor).m)
const days = computed(() => monthGrid(props.anchor))
const names = computed(() => {
  const f = new Intl.DateTimeFormat(locale.value, { weekday: 'short', timeZone: 'UTC' })
  return days.value.slice(0, 7).map((d) => f.format(new Date(`${d}T12:00:00Z`)))
})
const long = computed(
  () => new Intl.DateTimeFormat(locale.value, { dateStyle: 'full', timeZone: 'UTC' }),
)
const cells = computed(() =>
  days.value.map((day) => {
    const evs = props.events.filter((e) => covers(e, day, zone.value)).sort(byStart)
    return {
      day,
      label: long.value.format(new Date(`${day}T12:00:00Z`)),
      inMonth: parts(day).m === month.value,
      events: evs.slice(0, MAX),
      more: Math.max(0, evs.length - MAX),
      tasks: props.tasks.filter((x) => x.dueOn === day),
    }
  }),
)
const weeks = computed(() =>
  Array.from({ length: 6 }, (_, w) => cells.value.slice(w * 7, w * 7 + 7)),
)

const over = ref<Day | null>(null)
function dragStart(e: EventResource, ev: DragEvent): void {
  ev.dataTransfer?.setData('text/prodmee-event', e.id)
  if (ev.dataTransfer) ev.dataTransfer.effectAllowed = 'move'
}
function cellClick(day: Day, event: MouseEvent): void {
  const target = event.target as HTMLElement
  if (target.closest('button, a, input, [role="button"]')) return
  emit('add', day)
}
function drop(day: Day, ev: DragEvent): void {
  over.value = null
  const id = ev.dataTransfer?.getData('text/prodmee-event')
  if (id) emit('move', id, day, null)
}
</script>

<template>
  <div class="month" role="grid" :aria-label="t('calendar.views.month')" data-test="calendar-month">
    <div class="month__head" role="row">
      <span v-for="n in names" :key="n" class="month__name" role="columnheader">{{ n }}</span>
    </div>
    <div v-for="(week, w) in weeks" :key="w" class="month__week" role="row">
      <div
        v-for="cell in week"
        :key="cell.day"
        class="month__cell"
        :class="{
          'month__cell--out': !cell.inMonth,
          'month__cell--today': cell.day === today,
          'month__cell--over': over === cell.day,
        }"
        role="gridcell"
        :data-day="cell.day"
        :data-test="`calendar-day-${cell.day}`"
        @dragover.prevent="over = cell.day"
        @dragleave="over === cell.day && (over = null)"
        @drop.prevent="drop(cell.day, $event)"
        @click="cellClick(cell.day, $event)"
      >
        <button
          type="button"
          class="month__num"
          :aria-label="t('calendar.addOn', { day: cell.label })"
          :aria-current="cell.day === today ? 'date' : undefined"
          data-test="calendar-add-day"
          @click="emit('add', cell.day)"
        >
          {{ Number(cell.day.slice(8)) }}
        </button>
        <ul class="month__list">
          <li v-for="e in cell.events" :key="e.id">
            <EventChip
              :event="e"
              compact
              @open="emit('open', e)"
              @dragstart="dragStart(e, $event)"
            />
          </li>
          <li v-for="x in cell.tasks" :key="x.id"><TaskDue :task="x" /></li>
        </ul>
        <button
          v-if="cell.more"
          type="button"
          class="month__more"
          data-test="calendar-more"
          @click="emit('more', cell.day)"
        >
          {{ t('calendar.more', { n: cell.more }) }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.month {
  display: grid;
  grid-template-rows: auto repeat(6, minmax(7rem, 1fr));
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  overflow: hidden;
}
.month__head,
.month__week {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
}
.month__name {
  padding: var(--sp-2) var(--sp-3);
  border-bottom: var(--hairline) solid var(--border);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-semibold);
}
/* Only the first letter: capitalising every word gives "Febrero De 2028" in Spanish. */
.month__name::first-letter {
  text-transform: uppercase;
}
.month__cell {
  cursor: pointer;
  display: flex;
  flex-direction: column;
  gap: var(--sp-1);
  min-width: 0;
  padding: var(--sp-1) var(--sp-2) var(--sp-2);
  border-right: var(--hairline) solid var(--border);
  border-bottom: var(--hairline) solid var(--border);
  background: var(--card);
}
.month__cell:nth-child(7n) {
  border-right: 0;
}
.month__cell--out {
  background: transparent;
}
.month__cell--over {
  background: var(--red-glow);
  box-shadow: inset var(--ring-1) var(--red);
}
.month__num {
  align-self: flex-start;
  min-width: var(--sp-7);
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
  font-variant-numeric: tabular-nums;
  cursor: pointer;
}
.month__num:hover {
  background: var(--card2);
  color: var(--text);
}
.month__cell--today .month__num {
  background: var(--red);
  color: var(--white);
  font-weight: var(--fw-semibold);
}
.month__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--sp-1);
  margin: 0;
  padding: 0;
  list-style: none;
}
.month__more {
  align-self: flex-start;
  padding: 0 var(--sp-1);
  border: 0;
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
  cursor: pointer;
}
.month__cell--out .month__num {
  color: var(--text3);
}
.month__num:focus-visible,
.month__more:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
