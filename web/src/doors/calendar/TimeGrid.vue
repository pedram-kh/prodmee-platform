<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { EventResource, TaskResource } from '@/api/generated/prodmee'
import { byStart, covers, useZone } from './calendar'
import { hhmm, instant, local, type Day } from './dates'
import EventChip from './EventChip.vue'
import TaskDue from './TaskDue.vue'

/*
 * The week and the day (CH-010 T5a, T5b): a column per day; on top the all-day row (all-day events
 * and the tasks layer); below, 24 hours in the person's time zone (P3), timed events placed by their
 * start and length, side by side when they overlap. Each hour is a button that adds an event there;
 * drop an event in a column to move it to that time (snapped to 15 minutes), keeping its length.
 */
const props = defineProps<{
  days: Day[]
  today: Day
  events: EventResource[]
  tasks: TaskResource[]
}>()
const emit = defineEmits<{
  add: [day: Day, minutes: number | null]
  open: [event: EventResource]
  move: [id: string, day: Day, minutes: number | null]
}>()
const { t, locale } = useI18n()
const zone = useZone()
// The hours' gutter, then a column per day.
const columnsTemplate = computed(() => `3.5rem repeat(${props.days.length}, minmax(0, 1fr))`)
const HOURS = Array.from({ length: 24 }, (_, h) => h)

const head = computed(() => {
  const f = new Intl.DateTimeFormat(locale.value, {
    weekday: 'short',
    day: 'numeric',
    timeZone: 'UTC',
  })
  const full = new Intl.DateTimeFormat(locale.value, { dateStyle: 'full', timeZone: 'UTC' })
  return props.days.map((d) => ({
    day: d,
    short: f.format(new Date(`${d}T12:00:00Z`)),
    long: full.format(new Date(`${d}T12:00:00Z`)),
  }))
})

interface Placed {
  event: EventResource
  top: number
  height: number
  lane: number
  lanes: number
}
const columns = computed(() =>
  head.value.map((h) => {
    const allDay = props.events
      .filter((e) => e.allDay && covers(e, h.day, zone.value))
      .sort(byStart)
    const timed = props.events
      .filter((e) => !e.allDay && covers(e, h.day, zone.value))
      .sort(byStart)
    const dayStart = Date.parse(instant(h.day, 0, zone.value))
    const dayEnd = Date.parse(instant(h.day, 1440, zone.value))
    const span = dayEnd - dayStart
    const placed: Placed[] = []
    const ends: number[] = []
    for (const e of timed) {
      const s = Math.max(Date.parse(e.startsAt!), dayStart)
      const en = Math.min(Date.parse(e.endsAt!), dayEnd)
      let lane = ends.findIndex((x) => x <= s)
      if (lane < 0) lane = ends.push(en) - 1
      else ends[lane] = en
      placed.push({
        event: e,
        top: ((s - dayStart) / span) * 100,
        height: Math.max(((en - s) / span) * 100, 2),
        lane,
        lanes: 1,
      })
    }
    for (const p of placed) p.lanes = Math.max(1, ends.length)
    return { ...h, allDay, timed: placed, tasks: props.tasks.filter((x) => x.dueOn === h.day) }
  }),
)

const nowLine = ref<number | null>(null)
function tick(): void {
  const l = local(Date.now(), zone.value)
  nowLine.value = props.days.includes(l.day) ? (l.minutes / 1440) * 100 : null
}
tick()
watch(() => props.days, tick)

const scroller = ref<HTMLElement | null>(null)
onMounted(() =>
  nextTick(() => {
    if (scroller.value) scroller.value.scrollTop = (scroller.value.scrollHeight * 8) / 24
  }),
)

const over = ref<Day | null>(null)
function dragStart(e: EventResource, ev: DragEvent): void {
  ev.dataTransfer?.setData('text/prodmee-event', e.id)
  if (ev.dataTransfer) ev.dataTransfer.effectAllowed = 'move'
}
function drop(day: Day, ev: DragEvent, allDay: boolean): void {
  over.value = null
  const id = ev.dataTransfer?.getData('text/prodmee-event')
  if (!id) return
  if (allDay) {
    emit('move', id, day, null)
    return
  }
  const box = (ev.currentTarget as HTMLElement).getBoundingClientRect()
  const minutes = Math.round((((ev.clientY - box.top) / box.height) * 1440) / 15) * 15
  emit('move', id, day, Math.min(Math.max(minutes, 0), 1440 - 15))
}
</script>

<template>
  <div class="grid" data-test="calendar-grid">
    <div class="grid__head" :style="{ gridTemplateColumns: columnsTemplate }">
      <span class="grid__gutter" aria-hidden="true" />
      <span
        v-for="h in head"
        :key="h.day"
        class="grid__day"
        :class="{ 'grid__day--today': h.day === today }"
        :aria-label="h.long"
        >{{ h.short }}</span
      >
    </div>
    <div class="grid__allday" :style="{ gridTemplateColumns: columnsTemplate }">
      <span class="grid__gutter grid__label">{{ t('calendar.allDay') }}</span>
      <div
        v-for="c in columns"
        :key="c.day"
        class="grid__allday-cell"
        :class="{ 'grid__cell--over': over === `all-${c.day}` }"
        :data-test="`calendar-allday-${c.day}`"
        @dragover.prevent="over = `all-${c.day}`"
        @drop.prevent="drop(c.day, $event, true)"
        @click.self="emit('add', c.day, null)"
      >
        <EventChip
          v-for="e in c.allDay"
          :key="e.id"
          :event="e"
          compact
          @open="emit('open', e)"
          @dragstart="dragStart(e, $event)"
        />
        <TaskDue v-for="x in c.tasks" :key="x.id" :task="x" />
      </div>
    </div>
    <div ref="scroller" class="grid__body" :style="{ gridTemplateColumns: columnsTemplate }">
      <div class="grid__hours" aria-hidden="true">
        <span
          v-for="h in HOURS"
          :key="h"
          class="grid__hour"
          :style="{ top: `${(h / 24) * 100}%` }"
          >{{ hhmm(h * 60) }}</span
        >
      </div>
      <div
        v-for="c in columns"
        :key="c.day"
        class="grid__col"
        :class="{ 'grid__cell--over': over === c.day }"
        :data-test="`calendar-col-${c.day}`"
        @dragover.prevent="over = c.day"
        @dragleave="over === c.day && (over = null)"
        @drop.prevent="drop(c.day, $event, false)"
      >
        <button
          v-for="h in HOURS"
          :key="h"
          type="button"
          class="grid__slot"
          :aria-label="t('calendar.addAt', { day: c.long, time: hhmm(h * 60) })"
          :data-test="`calendar-slot-${c.day}-${h}`"
          @click="emit('add', c.day, h * 60)"
        />
        <div
          v-for="p in c.timed"
          :key="p.event.id"
          class="grid__event"
          :style="{
            top: `${p.top}%`,
            height: `${p.height}%`,
            left: `${(p.lane / p.lanes) * 100}%`,
            width: `${100 / p.lanes}%`,
          }"
        >
          <EventChip
            :event="p.event"
            compact
            @open="emit('open', p.event)"
            @dragstart="dragStart(p.event, $event)"
          />
        </div>
        <span
          v-if="nowLine !== null && c.day === today"
          class="grid__now"
          :style="{ top: `${nowLine}%` }"
          aria-hidden="true"
        />
      </div>
    </div>
  </div>
</template>

<style scoped>
.grid {
  display: grid;
  grid-template-rows: auto auto minmax(0, 1fr);
  min-height: 0;
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  overflow: hidden;
}
.grid__head,
.grid__allday,
.grid__body {
  display: grid;
}
.grid__head {
  border-bottom: var(--hairline) solid var(--border);
}
.grid__day {
  padding: var(--sp-2);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-semibold);
  text-align: center;
}
/* Only the first letter: capitalising every word gives "Febrero De 2028" in Spanish. */
.grid__day::first-letter {
  text-transform: uppercase;
}
.grid__day--today {
  color: var(--red-text);
}
.grid__allday {
  border-bottom: var(--hairline) solid var(--border);
}
.grid__label {
  padding: var(--sp-2) var(--sp-1);
  color: var(--text3);
  font-size: var(--fs-xs);
}
.grid__allday-cell {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: var(--sp-1);
  min-height: var(--control-h);
  padding: var(--sp-1);
  border-left: var(--hairline) solid var(--border);
}
.grid__body {
  position: relative;
  overflow-y: auto;
}
.grid__hours {
  position: relative;
}
/* Each hour's label is centred on its line (placed by the hour, as the events are). */
.grid__hour {
  position: absolute;
  right: 0;
  left: 0;
  padding: 0 var(--sp-1);
  line-height: var(--lh-tight);
  color: var(--text3);
  font-size: var(--fs-xs);
  font-variant-numeric: tabular-nums;
  text-align: right;
  transform: translateY(-50%);
}
.grid__hour:first-child {
  visibility: hidden;
}
.grid__col {
  position: relative;
  display: grid;
  grid-template-rows: repeat(24, var(--control-h));
  border-left: var(--hairline) solid var(--border);
}
.grid__slot {
  border: 0;
  border-top: var(--hairline) solid var(--border);
  background: transparent;
  cursor: pointer;
}
.grid__slot:hover {
  background: var(--card2);
}
.grid__slot:focus-visible {
  outline: none;
  box-shadow: inset var(--focus-ring);
}
.grid__event {
  position: absolute;
  display: flex;
  padding: 0 var(--sp-1);
}
.grid__event :deep(.chip) {
  align-items: flex-start;
  height: 100%;
  overflow: hidden;
}
.grid__cell--over {
  background: var(--red-glow);
}
.grid__now {
  position: absolute;
  right: 0;
  left: 0;
  height: var(--hairline);
  background: var(--red);
  pointer-events: none;
}
</style>
