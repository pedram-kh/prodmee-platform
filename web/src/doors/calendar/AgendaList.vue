<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { EventResource, TaskResource } from '@/api/generated/prodmee'
import { byStart, covers, useZone } from './calendar'
import { addDays, daysBetween, type Day } from './dates'
import EventChip from './EventChip.vue'
import TaskDue from './TaskDue.vue'

/*
 * The phone's calendar (CH-010 T5f): an agenda, day by day, of the range's days that have something
 * (events, and due tasks when the layer is on); today is marked. "+ New event" is on the page.
 */
const props = defineProps<{
  from: Day
  to: Day
  today: Day
  events: EventResource[]
  tasks: TaskResource[]
}>()
const emit = defineEmits<{ open: [event: EventResource] }>()
const { t, locale } = useI18n()
const zone = useZone()

const days = computed(() => {
  const f = new Intl.DateTimeFormat(locale.value, {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'UTC',
  })
  const out = []
  for (let i = 0; i <= daysBetween(props.from, props.to); i++) {
    const day = addDays(props.from, i)
    const events = props.events.filter((e) => covers(e, day, zone.value)).sort(byStart)
    const tasks = props.tasks.filter((x) => x.dueOn === day)
    if (events.length || tasks.length)
      out.push({ day, label: f.format(new Date(`${day}T12:00:00Z`)), events, tasks })
  }
  return out
})
</script>

<template>
  <div class="agenda" data-test="calendar-agenda">
    <p v-if="days.length === 0" class="agenda__empty" data-test="calendar-agenda-empty">
      {{ t('calendar.agenda.empty') }}
    </p>
    <section v-for="d in days" :key="d.day" class="agenda__day" :data-test="`agenda-${d.day}`">
      <h2 class="agenda__title" :class="{ 'agenda__title--today': d.day === today }">
        {{ d.label }}<span v-if="d.day === today"> · {{ t('calendar.today') }}</span>
      </h2>
      <ul class="agenda__list">
        <li v-for="e in d.events" :key="e.id"><EventChip :event="e" @open="emit('open', e)" /></li>
        <li v-for="x in d.tasks" :key="x.id"><TaskDue :task="x" /></li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.agenda {
  display: grid;
  gap: var(--sp-5);
}
.agenda__empty {
  margin: 0;
  padding: var(--sp-8) 0;
  color: var(--text2);
  text-align: center;
}
.agenda__day {
  display: grid;
  gap: var(--sp-2);
}
.agenda__title {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
/* Only the first letter: capitalising every word gives "Febrero De 2028" in Spanish. */
.agenda__title::first-letter {
  text-transform: uppercase;
}
.agenda__title--today {
  color: var(--red-text);
}
.agenda__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.agenda__list :deep(.chip) {
  padding: var(--sp-3);
  font-size: var(--fs-sm);
}
</style>
