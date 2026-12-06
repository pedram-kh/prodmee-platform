<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { ChevronLeft, ChevronRight, Plus, Rss } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import {
  v1CompanyMembersIndex,
  v1EventsIndex,
  v1EventsUpdate,
  v1ProjectsIndex,
  type EventRequest,
  type EventResource,
  type TaskResource,
  type V1EventsIndexParams,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmCheckbox,
  PmField,
  PmLiveRegion,
  PmNotice,
  PmPageHeader,
  PmSelect,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import AgendaList from './AgendaList.vue'
import { TYPES, VIEWS, eventDays, useZone, type CalendarView } from './calendar'
import {
  addDays,
  addMonths,
  daysBetween,
  instant,
  local,
  monthGrid,
  newEventStart,
  parts,
  startOfWeek,
  today as todayIn,
  type Day,
} from './dates'
import EventDialog from './EventDialog.vue'
import MonthView from './MonthView.vue'
import SubscribeDialog from './SubscribeDialog.vue'
import TimeGrid from './TimeGrid.vue'

/*
 * The calendar (CH-010 T5; prototype L1978–L2052, the producer's month): Month | Week | Day as link
 * tabs, ‹ Today ›, a filter (All, Mine, a project), the tasks layer (remembered on this device), the
 * type legend; add by a day or a slot; drag to move; an event in a dialog. On a phone, the agenda.
 * Everything in the address (?view, ?day, ?filter, ?event). The company's own people only (T7).
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const company = useCompanyStore()
const toast = useToast()
const isPhone = useIsPhone()
const zone = useZone()

const q = (key: string) =>
  typeof route.query[key] === 'string' ? (route.query[key] as string) : ''
const view = computed<CalendarView>(() =>
  (VIEWS as readonly string[]).includes(q('view')) ? (q('view') as CalendarView) : 'month',
)
const today = computed(() => todayIn(zone.value))
const anchor = computed<Day>(() => (/^\d{4}-\d{2}-\d{2}$/.test(q('day')) ? q('day') : today.value))
const filter = computed(() => q('filter'))
const openEvent = computed(() => q('event') || null)

function set(patch: Record<string, string | null>): void {
  const query: Record<string, string> = {}
  for (const [k, v] of Object.entries({ ...route.query, ...patch })) {
    if (typeof v === 'string' && v !== '') query[k] = v
  }
  void router.replace({ query })
}

// The range shown: the month's six weeks; the week (Monday first); the day. The phone: the month.
const range = computed<{ from: Day; to: Day }>(() => {
  if (isPhone.value) {
    const { y, m } = parts(anchor.value)
    const first = `${y}-${String(m).padStart(2, '0')}-01`
    return { from: first, to: addDays(addMonths(first, 1), -1) }
  }
  if (view.value === 'week') {
    const from = startOfWeek(anchor.value)
    return { from, to: addDays(from, 6) }
  }
  if (view.value === 'day') return { from: anchor.value, to: anchor.value }
  const grid = monthGrid(anchor.value)
  return { from: grid[0]!, to: grid[41]! }
})
const days = computed(() =>
  Array.from({ length: daysBetween(range.value.from, range.value.to) + 1 }, (_, i) =>
    addDays(range.value.from, i),
  ),
)

const TASKS_KEY = 'prodmee.calendar.tasks'
const withTasks = ref(false)
try {
  withTasks.value = localStorage.getItem(TASKS_KEY) === '1'
} catch {
  // A private window: the layer starts off.
}
watch(withTasks, (on) => {
  try {
    localStorage.setItem(TASKS_KEY, on ? '1' : '0')
  } catch {
    // Not remembered.
  }
})

const events = ref<EventResource[]>([])
const tasks = ref<TaskResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
async function load(): Promise<void> {
  state.value = 'loading'
  const params: Record<string, string> = { from: range.value.from, to: range.value.to }
  if (filter.value === 'mine') params['filter[mine]'] = 'true'
  else if (filter.value) params['filter[project]'] = filter.value
  if (withTasks.value) params.withTasks = 'true'
  try {
    const response = await v1EventsIndex(params as unknown as V1EventsIndexParams)
    if (response.status === 200) {
      events.value = response.data.data
      tasks.value = response.data.tasks
      state.value = 'ready'
    } else state.value = 'error'
  } catch {
    state.value = 'error'
  }
}

const people = ref<SelectOption[]>([])
const projects = ref<SelectOption[]>([])
async function loadChoices(): Promise<void> {
  const [members, listed] = await Promise.all([
    v1CompanyMembersIndex({ limit: 100 }),
    v1ProjectsIndex({ limit: 100 }),
  ])
  if (members.status === 200)
    people.value = members.data.data
      .filter((m) => m.status === 'active' && m.role !== 'external')
      .map((m) => ({ value: m.user.id, label: m.user.name }))
  if (listed.status === 200)
    projects.value = listed.data.data
      .filter((p) => p.audience === 'internal' && !p.archivedAt)
      .map((p) => ({ value: p.id, label: p.title }))
}
onMounted(() => Promise.all([load(), loadChoices()]))
watch(
  [() => range.value.from, () => range.value.to, filter, withTasks, () => company.activeId],
  () => void load(),
)

const filterOptions = computed<SelectOption[]>(() => [
  { value: '', label: t('calendar.filters.all') },
  { value: 'mine', label: t('calendar.filters.mine') },
  ...projects.value,
])

const title = computed(() => {
  if (view.value === 'day' && !isPhone.value)
    return new Intl.DateTimeFormat(locale.value, { dateStyle: 'full', timeZone: 'UTC' }).format(
      new Date(`${anchor.value}T12:00:00Z`),
    )
  if (view.value === 'week' && !isPhone.value) {
    const f = new Intl.DateTimeFormat(locale.value, {
      day: 'numeric',
      month: 'short',
      timeZone: 'UTC',
    })
    return `${f.format(new Date(`${range.value.from}T12:00:00Z`))} – ${f.format(new Date(`${range.value.to}T12:00:00Z`))}`
  }
  return new Intl.DateTimeFormat(locale.value, {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(`${anchor.value}T12:00:00Z`))
})
function step(n: number): void {
  const next =
    isPhone.value || view.value === 'month'
      ? addMonths(anchor.value, n)
      : addDays(anchor.value, view.value === 'week' ? 7 * n : n)
  set({ day: next })
}

// New events: from a slot (an hour), from the month (CH-011 X4: a one-hour timed event, the next
// full hour today, otherwise 10:00; "All day" is a tick box in the dialog) or from the phone's agenda
// (all day); the filter's project is preset.
const draft = ref<{ day: Day; minutes: number | null; projectId: string | null } | null>(null)
function addFromMonth(day: Day): void {
  add(day, newEventStart(day, zone.value))
}
function add(day: Day, minutes: number | null = null): void {
  draft.value = {
    day,
    minutes,
    projectId: filter.value && filter.value !== 'mine' ? filter.value : null,
  }
}
function closeDialog(): void {
  draft.value = null
  set({ event: null })
}
function saved(e: EventResource): void {
  draft.value = null
  set({ event: null })
  events.value = [...events.value.filter((x) => x.id !== e.id), e]
}
function deleted(id: string): void {
  events.value = events.value.filter((x) => x.id !== id)
  set({ event: null })
}

// Drag to move (T5b): an all-day event by whole days; a timed one to the slot dropped on (keeping
// its length), or to the same time on another day (the month).
const message = ref('')
// CH-010 T6, P8: the subscribe link, in a dialog.
const subscribing = ref(false)
async function move(id: string, day: Day, minutes: number | null): Promise<void> {
  const e = events.value.find((x) => x.id === id)
  if (!e || !e.can.update) return
  let body: Record<string, unknown>
  if (e.allDay) {
    const shift = daysBetween(e.startsOn!, day)
    if (shift === 0) return
    body = { allDay: true, startsOn: day, endsOn: e.endsOn ? addDays(e.endsOn, shift) : null }
  } else {
    const length = Date.parse(e.endsAt!) - Date.parse(e.startsAt!)
    const start = local(e.startsAt!, zone.value)
    const at = instant(day, minutes ?? start.minutes, zone.value)
    if (at === new Date(e.startsAt!).toISOString().replace('.000Z', 'Z')) return
    body = {
      allDay: false,
      startsAt: at,
      endsAt: new Date(Date.parse(at) + length).toISOString().replace('.000Z', 'Z'),
    }
  }
  const response = await v1EventsUpdate(id, body as unknown as EventRequest)
  if (response.status === 200) {
    const moved = response.data.data
    events.value = events.value.map((x) => (x.id === id ? moved : x))
    message.value = t('calendar.moved', {
      title: moved.title,
      day: eventDays(moved, zone.value).first,
    })
    toast.show(message.value, 'ok')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="cal">
    <PmPageHeader :title="t('calendar.title')">
      <template #actions>
        <PmButton
          :icon="Rss"
          :icon-only="isPhone"
          :label="t('calendar.subscribe')"
          data-test="calendar-subscribe"
          @click="subscribing = true"
          >{{ t('calendar.subscribe') }}</PmButton
        >
        <PmButton
          variant="primary"
          :icon="Plus"
          data-test="calendar-new"
          @click="
            isPhone ? add(anchor) : view === 'month' ? addFromMonth(anchor) : add(anchor, 600)
          "
          >{{ t('calendar.new') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <nav
      v-if="!isPhone"
      class="cal__views"
      :aria-label="t('calendar.views.label')"
      data-test="calendar-views"
    >
      <RouterLink
        v-for="v in VIEWS"
        :key="v"
        :to="{ query: { ...route.query, view: v } }"
        class="cal__view"
        :class="{ 'cal__view--on': view === v }"
        :aria-current="view === v ? 'page' : undefined"
        :data-test="`calendar-view-${v}`"
        >{{ t(`calendar.views.${v}`) }}</RouterLink
      >
    </nav>
    <div class="cal__bar">
      <div class="cal__nav">
        <PmButton
          size="sm"
          :icon="ChevronLeft"
          icon-only
          :label="t('calendar.previous')"
          data-test="calendar-prev"
          @click="step(-1)"
        />
        <PmButton size="sm" data-test="calendar-today" @click="set({ day: null })">{{
          t('calendar.today')
        }}</PmButton>
        <PmButton
          size="sm"
          :icon="ChevronRight"
          icon-only
          :label="t('calendar.next')"
          data-test="calendar-next"
          @click="step(1)"
        />
        <h2 class="cal__title" data-test="calendar-title">{{ title }}</h2>
      </div>
      <div class="cal__filters">
        <PmField :label="t('calendar.filters.label')">
          <PmSelect
            :model-value="filter"
            :options="filterOptions"
            data-test="calendar-filter"
            @update:model-value="set({ filter: $event })"
          />
        </PmField>
        <PmCheckbox
          v-model="withTasks"
          :label="t('calendar.tasksLayer')"
          data-test="calendar-tasks-layer"
        />
      </div>
    </div>
    <ul class="cal__legend" :aria-label="t('calendar.legend')" data-test="calendar-legend">
      <li v-for="type in TYPES" :key="type" class="cal__key" :class="`cal__key--${type}`">
        {{ t(`calendar.types.${type}`) }}
      </li>
    </ul>
    <PmNotice v-if="state === 'error'" tone="error">{{ t('calendar.loadFailed') }}</PmNotice>
    <AgendaList
      v-else-if="isPhone"
      :from="range.from"
      :to="range.to"
      :today="today"
      :events="events"
      :tasks="tasks"
      @open="(e) => set({ event: e.id })"
    />
    <MonthView
      v-else-if="view === 'month'"
      :anchor="anchor"
      :today="today"
      :events="events"
      :tasks="tasks"
      @add="addFromMonth"
      @open="(e) => set({ event: e.id })"
      @more="(day) => set({ view: 'day', day })"
      @move="move"
    />
    <TimeGrid
      v-else
      :days="days"
      :today="today"
      :events="events"
      :tasks="tasks"
      @add="add"
      @open="(e) => set({ event: e.id })"
      @move="move"
    />
    <PmLiveRegion :message="message" />
    <SubscribeDialog v-model:open="subscribing" />
    <EventDialog
      :event-id="draft ? null : openEvent"
      :draft="draft"
      :people="people"
      :projects="projects"
      @close="closeDialog"
      @saved="saved"
      @deleted="deleted"
    />
  </div>
</template>

<style scoped>
.cal {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-4);
  min-height: 0;
}
.cal__views {
  display: flex;
  gap: var(--sp-6);
  border-bottom: var(--hairline) solid var(--border);
}
.cal__view {
  margin-bottom: calc(var(--hairline) * -1);
  padding: var(--sp-3) 0;
  border-bottom: var(--bw-top-accent) solid transparent;
  color: var(--text2);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-decoration: none;
}
.cal__view:hover {
  color: var(--text);
}
.cal__view--on {
  border-bottom-color: var(--red);
  color: var(--text);
}
.cal__view:focus-visible {
  border-radius: var(--r-sm);
  outline: none;
  box-shadow: var(--focus-ring);
}
.cal__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  justify-content: space-between;
  gap: var(--sp-4);
}
.cal__nav {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
}
.cal__title {
  margin: 0 0 0 var(--sp-3);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
/* Only the first letter: capitalising every word gives "Febrero De 2028" in Spanish. */
.cal__title::first-letter {
  text-transform: uppercase;
}
.cal__filters {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-4);
}
.cal__filters > :first-child {
  min-width: 12rem;
}
.cal__legend {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.cal__key {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  color: var(--text2);
  font-size: var(--fs-xs);
}
.cal__key::before {
  width: var(--dot-sm);
  height: var(--dot-sm);
  border-radius: var(--r-pill);
  background: var(--event-other);
  content: '';
}
.cal__key--meeting::before {
  background: var(--event-meeting);
}
.cal__key--shoot::before {
  background: var(--event-shoot);
}
.cal__key--deadline::before {
  background: var(--event-deadline);
}
.cal__key--delivery::before {
  background: var(--event-delivery);
}
.cal__key--callback::before {
  background: var(--event-callback);
}
.cal__key--other::before {
  background: var(--event-other);
}
</style>
