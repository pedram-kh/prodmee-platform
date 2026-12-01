<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { EventResource } from '@/api/generated/prodmee'
import { timeRange, useZone } from './calendar'

/*
 * An event on the calendar (CH-010; design system §11 "Calendar"): the type's colour as a 3px start
 * border and tint, the time (timed events) and the title; a lock-free button that opens it. Draggable
 * when the person may change it (the dialog's fields are the keyboard's and the phone's way).
 */
const props = defineProps<{ event: EventResource; compact?: boolean }>()
const emit = defineEmits<{ open: []; dragstart: [e: DragEvent] }>()
const { t, locale } = useI18n()
const zone = useZone()
const time = computed(() => timeRange(props.event, zone.value, locale.value))
// The visible text (time, title) comes first in the spoken name; the type and project follow.
const extra = computed(() =>
  [t(`calendar.types.${props.event.type}`), props.event.project?.title].filter(Boolean).join(' · '),
)
const label = computed(() =>
  [time.value, props.event.title, extra.value].filter(Boolean).join(' · '),
)
</script>

<template>
  <button
    type="button"
    class="chip"
    :class="[`chip--${event.type}`, { 'chip--compact': compact }]"
    :draggable="event.can.update"
    :title="label"
    :data-event="event.id"
    data-test="event-chip"
    @click.stop="emit('open')"
    @dragstart="emit('dragstart', $event)"
  >
    <span v-if="time && !compact" class="chip__time">{{ time }}</span>
    <span v-else-if="time" class="chip__time">{{ time.split('–')[0] }}</span>
    <span class="chip__title">{{ event.title }}</span>
    <span class="visually-hidden"> · {{ extra }}</span>
  </button>
</template>

<style scoped>
.chip {
  display: flex;
  gap: var(--sp-1);
  align-items: baseline;
  width: 100%;
  min-width: 0;
  padding: var(--sp-1) var(--sp-2);
  border: 0;
  border-left: var(--bw-top-accent) solid var(--event-other);
  border-radius: var(--r-sm);
  background: var(--event-other-glow);
  color: var(--text);
  font: inherit;
  font-size: var(--fs-xs);
  text-align: left;
  cursor: pointer;
}
.chip:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.chip__time {
  flex: none;
  color: var(--text2);
  font-variant-numeric: tabular-nums;
}
.chip__title {
  overflow: hidden;
  font-weight: var(--fw-medium);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.chip--meeting {
  border-left-color: var(--event-meeting);
  background: var(--event-meeting-glow);
}
.chip--shoot {
  border-left-color: var(--event-shoot);
  background: var(--event-shoot-glow);
}
.chip--deadline {
  border-left-color: var(--event-deadline);
  background: var(--event-deadline-glow);
}
.chip--delivery {
  border-left-color: var(--event-delivery);
  background: var(--event-delivery-glow);
}
.chip--callback {
  border-left-color: var(--event-callback);
  background: var(--event-callback-glow);
}
.chip--other {
  border-left-color: var(--event-other);
  background: var(--event-other-glow);
}
</style>
