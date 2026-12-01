<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1EventsDestroy,
  v1EventsInviteesUpdate,
  v1EventsShow,
  v1EventsStore,
  v1EventsUpdate,
  type EventRequest,
  type EventResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import {
  PmButton,
  PmCheckbox,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSelect,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { TYPES, useZone } from './calendar'
import { addDays, hhmm, instant, local, minutesOf, type Day } from './dates'

/*
 * An event (CH-010 T4, T5b, T5d): new (from a day or a slot) or open (?event=). Those who may change
 * it (a personal event: its creator; a project event: also owners and admins) get the form: title,
 * type, project, all day, the dates and times (the keyboard's and the phone's way to move it), the
 * invitees; Delete (confirmed). Others read it. Times are in the person's time zone (P3), named.
 */
const props = defineProps<{
  eventId: string | null
  draft: { day: Day; minutes: number | null; projectId: string | null } | null
  people: SelectOption[]
  projects: SelectOption[]
}>()
const emit = defineEmits<{ close: []; saved: [event: EventResource]; deleted: [id: string] }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const zone = useZone()

const open = computed({
  get: () => props.eventId !== null || props.draft !== null,
  set: (value: boolean) => {
    if (!value) emit('close')
  },
})
const event = ref<EventResource | null>(null)
const form = reactive({
  title: '',
  type: 'other',
  projectId: '',
  allDay: true,
  startsOn: '',
  endsOn: '',
  startTime: '10:00',
  endDay: '',
  endTime: '11:00',
  invitees: [] as string[],
})
const saving = ref(false)
const failure = ref<string | null>(null)
const editable = computed(() => event.value === null || event.value.can.update)

function fill(e: EventResource): void {
  event.value = e
  const z = zone.value
  const start = e.allDay ? null : local(e.startsAt!, z)
  const end = e.allDay ? null : local(e.endsAt!, z)
  Object.assign(form, {
    title: e.title,
    type: e.type,
    projectId: e.project?.id ?? '',
    allDay: e.allDay,
    startsOn: e.allDay ? e.startsOn : start!.day,
    endsOn: e.endsOn ?? '',
    startTime: start ? hhmm(start.minutes) : '10:00',
    endDay: end ? end.day : (e.startsOn ?? ''),
    endTime: end ? hhmm(end.minutes) : '11:00',
    invitees: e.invitees.map((p) => p.id),
  })
}

watch(
  () => [props.eventId, props.draft] as const,
  async ([id, draft]) => {
    event.value = null
    failure.value = null
    if (draft) {
      const timed = draft.minutes !== null
      const start = draft.minutes ?? 600
      Object.assign(form, {
        title: '',
        type: 'other',
        projectId: draft.projectId ?? '',
        allDay: !timed,
        startsOn: draft.day,
        endsOn: '',
        startTime: hhmm(start),
        endDay: start + 60 >= 1440 ? addDays(draft.day, 1) : draft.day,
        endTime: hhmm((start + 60) % 1440),
        invitees: [],
      })
      return
    }
    if (!id) return
    const shown = await v1EventsShow(id)
    if (shown.status === 200) fill(shown.data.data)
    else failure.value = t(errorMessageKey(shown.data, shown.status))
  },
  { immediate: true },
)

const typeOptions = computed<SelectOption[]>(() =>
  TYPES.map((v) => ({ value: v, label: t(`calendar.types.${v}`) })),
)
const projectOptions = computed<SelectOption[]>(() => {
  const list = [{ value: '', label: t('calendar.event.personal') }, ...props.projects]
  const p = event.value?.project
  return p && !list.some((o) => o.value === p.id)
    ? [...list, { value: p.id, label: p.title }]
    : list
})

function body(): EventRequest {
  const z = zone.value
  return (form.allDay
    ? {
        title: form.title.trim(),
        type: form.type,
        projectId: form.projectId || null,
        allDay: true,
        startsOn: form.startsOn,
        endsOn: form.endsOn && form.endsOn !== form.startsOn ? form.endsOn : null,
      }
    : {
        title: form.title.trim(),
        type: form.type,
        projectId: form.projectId || null,
        allDay: false,
        startsAt: instant(form.startsOn, minutesOf(form.startTime), z),
        endsAt: instant(form.endDay || form.startsOn, minutesOf(form.endTime), z),
      }) as unknown as EventRequest
}

async function save(): Promise<void> {
  saving.value = true
  failure.value = null
  const id = event.value?.id
  const response = id
    ? await v1EventsUpdate(id, body())
    : await v1EventsStore({ ...body(), invitees: form.invitees } as unknown as EventRequest)
  let saved = response.status === 200 || response.status === 201 ? response.data.data : null
  if (saved && id) {
    const before = [...(event.value?.invitees.map((p) => p.id) ?? [])].sort().join()
    if ([...form.invitees].sort().join() !== before) {
      const invited = await v1EventsInviteesUpdate(id, { invitees: form.invitees })
      saved = invited.status === 200 ? invited.data.data : null
      if (!saved) failure.value = t(errorMessageKey(invited.data, invited.status))
    }
  } else if (!saved) failure.value = t(errorMessageKey(response.data, response.status))
  saving.value = false
  if (saved) {
    toast.show(t(id ? 'calendar.event.saved' : 'calendar.event.added'), 'ok')
    emit('saved', saved)
  }
}

async function remove(): Promise<void> {
  if (!event.value) return
  const ok = await confirm({
    title: t('calendar.event.deleteTitle'),
    message: t('calendar.event.deleteConfirm', { title: event.value.title }),
    confirmLabel: t('calendar.event.delete'),
    danger: true,
  })
  if (!ok) return
  const id = event.value.id
  const response = await v1EventsDestroy(id)
  if (response.status === 204) {
    toast.show(t('calendar.event.deleted'), 'ok')
    emit('deleted', id)
  } else toast.show(t('errors.generic'), 'error')
}

function toggle(id: string, on: boolean): void {
  form.invitees = on ? [...form.invitees, id] : form.invitees.filter((x) => x !== id)
}
const when = computed(() => {
  const e = event.value
  if (!e) return ''
  const f = new Intl.DateTimeFormat(locale.value, {
    timeZone: e.allDay ? 'UTC' : zone.value,
    dateStyle: 'medium',
    ...(e.allDay ? {} : { timeStyle: 'short' }),
  })
  if (e.allDay) {
    const a = f.format(new Date(`${e.startsOn}T00:00:00Z`))
    return e.endsOn ? `${a} – ${f.format(new Date(`${e.endsOn}T00:00:00Z`))}` : a
  }
  return `${f.format(new Date(e.startsAt!))} – ${f.format(new Date(e.endsAt!))}`
})
</script>

<template>
  <PmDialog v-model:open="open" size="lg" :title="event?.title ?? t('calendar.event.new')">
    <div class="ev" data-test="event-dialog">
      <PmNotice v-if="event?.project?.archived" tone="info" data-test="event-archived">{{
        t('calendar.event.archivedProject')
      }}</PmNotice>
      <form v-if="editable" id="event-form" class="ev__form" @submit.prevent="save">
        <PmField :label="t('calendar.event.title')" required>
          <PmInput v-model="form.title" maxlength="200" data-test="event-title" />
        </PmField>
        <div class="ev__row">
          <PmField :label="t('calendar.event.type')">
            <PmSelect v-model="form.type" :options="typeOptions" data-test="event-type" />
          </PmField>
          <PmField
            :label="t('calendar.event.project')"
            :hint="form.projectId ? undefined : t('calendar.event.personalHint')"
          >
            <PmSelect
              v-model="form.projectId"
              :options="projectOptions"
              data-test="event-project"
            />
          </PmField>
        </div>
        <PmCheckbox
          v-model="form.allDay"
          :label="t('calendar.event.allDay')"
          data-test="event-all-day"
        />
        <div v-if="form.allDay" class="ev__row">
          <PmField :label="t('calendar.event.startsOn')">
            <PmInput v-model="form.startsOn" type="date" required data-test="event-starts-on" />
          </PmField>
          <PmField :label="t('calendar.event.endsOn')">
            <PmInput
              v-model="form.endsOn"
              type="date"
              :min="form.startsOn"
              data-test="event-ends-on"
            />
          </PmField>
        </div>
        <template v-else>
          <div class="ev__row">
            <PmField :label="t('calendar.event.starts')">
              <PmInput v-model="form.startsOn" type="date" required data-test="event-start-day" />
            </PmField>
            <PmField :label="t('calendar.event.startTime')">
              <PmInput v-model="form.startTime" type="time" required data-test="event-start-time" />
            </PmField>
          </div>
          <div class="ev__row">
            <PmField :label="t('calendar.event.ends')">
              <PmInput v-model="form.endDay" type="date" required data-test="event-end-day" />
            </PmField>
            <PmField :label="t('calendar.event.endTime')">
              <PmInput v-model="form.endTime" type="time" required data-test="event-end-time" />
            </PmField>
          </div>
          <p class="ev__zone" data-test="event-zone">{{ t('calendar.event.zone', { zone }) }}</p>
        </template>
        <fieldset class="ev__invitees" data-test="event-invitees">
          <legend class="ev__legend">{{ t('calendar.event.invitees') }}</legend>
          <p class="ev__hint">
            {{
              t(
                form.projectId
                  ? 'calendar.event.inviteesProject'
                  : 'calendar.event.inviteesPersonal',
              )
            }}
          </p>
          <div class="ev__people">
            <PmCheckbox
              v-for="p in people"
              :key="p.value"
              :model-value="form.invitees.includes(p.value)"
              :label="p.label"
              @update:model-value="toggle(p.value, $event)"
            />
          </div>
        </fieldset>
        <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
      </form>
      <dl v-else-if="event" class="ev__facts" data-test="event-facts">
        <div>
          <dt>{{ t('calendar.event.when') }}</dt>
          <dd>{{ when }}</dd>
        </div>
        <div>
          <dt>{{ t('calendar.event.type') }}</dt>
          <dd>{{ t(`calendar.types.${event.type}`) }}</dd>
        </div>
        <div>
          <dt>{{ t('calendar.event.project') }}</dt>
          <dd>{{ event.project?.title ?? t('calendar.event.personal') }}</dd>
        </div>
        <div>
          <dt>{{ t('calendar.event.createdBy') }}</dt>
          <dd>{{ event.createdBy?.name ?? '—' }}</dd>
        </div>
        <div class="ev__wide">
          <dt>{{ t('calendar.event.invitees') }}</dt>
          <dd>{{ event.invitees.map((p) => p.name).join(', ') || '—' }}</dd>
        </div>
      </dl>
      <PmNotice v-else-if="failure" tone="error">{{ failure }}</PmNotice>
    </div>
    <template #footer>
      <PmButton
        v-if="event?.can.delete"
        :icon="Trash2"
        variant="danger"
        data-test="event-delete"
        @click="remove"
        >{{ t('calendar.event.delete') }}</PmButton
      >
      <PmButton @click="emit('close')">{{ t('ui.close') }}</PmButton>
      <PmButton
        v-if="editable"
        type="submit"
        form="event-form"
        variant="primary"
        :loading="saving"
        data-test="event-save"
        >{{ t('calendar.event.save') }}</PmButton
      >
    </template>
  </PmDialog>
</template>

<style scoped>
.ev {
  display: grid;
  gap: var(--sp-5);
}
.ev__form {
  display: grid;
  gap: var(--sp-4);
}
.ev__row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-4);
}
.ev__zone,
.ev__hint {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.ev__invitees {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  border: 0;
}
.ev__legend {
  padding: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
.ev__people {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr));
  gap: var(--sp-2);
  max-height: 12rem;
  overflow-y: auto;
}
.ev__facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-4);
  margin: 0;
}
.ev__facts dt {
  color: var(--text2);
  font-size: var(--fs-xs);
}
.ev__facts dd {
  margin: var(--sp-1) 0 0;
  color: var(--text);
  font-size: var(--fs-sm);
}
.ev__wide {
  grid-column: 1 / -1;
}
@media (max-width: 760px) {
  .ev__row,
  .ev__facts {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
