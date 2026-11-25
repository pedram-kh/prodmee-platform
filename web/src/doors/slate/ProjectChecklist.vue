<script setup lang="ts">
import { ChevronDown } from '@lucide/vue'
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsChecklist, type ProjectDetailResource } from '@/api/generated/prodmee'
import { PmIcon, useToast } from '@/shared/design-system'
import { shortDate } from '@/shared/time'
import { phaseOfStage } from './checklistPhase'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'

/*
 * The production checklist (prototype checklistBlock and toggleCheck, 3481-3527): 27 items in six
 * phases, "x/27 · y%". Each tick sends the value wanted (never a flip) and shows who ticked it and
 * when (D7). Only those who may change the project tick.
 * CH-001 Pedram's look W3: an accordion. Each phase is a button (its name, "done/total", a chevron)
 * that opens and closes its items; the phase of the project's stage is open at first, the others
 * closed. What the person opens is kept while they stay on the project (the panel stays mounted
 * across tabs); nothing is stored. Everyone can open and close; only those who may change tick.
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const emit = defineEmits<{ changed: [project: ProjectDetailResource] }>()
const { t, locale } = useI18n()
const toast = useToast()
const slate = useSlateStore()
const labels = useSlateLabels()
const busy = ref<string | null>(null)
const id = useId()

const ticked = computed(() => new Map(props.project.checklist.items.map((i) => [i.key, i])))
const percent = computed(() =>
  Math.round((props.project.checklist.done / props.project.checklist.total) * 100),
)
const phases = computed(() =>
  (slate.meta?.checklist ?? []).map((p) => ({
    ...p,
    done: p.items.filter((key) => ticked.value.has(key)).length,
  })),
)

// The open phases: the stage's phase at first; another project starts again from its own stage.
const open = ref(new Set<string>())
watch(
  () => props.project.id,
  () => {
    open.value = new Set([phaseOfStage(props.project.stage)])
  },
  { immediate: true },
)
function flip(phase: string): void {
  const next = new Set(open.value)
  if (next.has(phase)) next.delete(phase)
  else next.add(phase)
  open.value = next
}

async function toggle(key: string, done: boolean): Promise<void> {
  busy.value = key
  const response = await v1ProjectsChecklist(props.project.id, key, { done })
  busy.value = null
  if (response.status === 200) emit('changed', response.data.data)
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="check" data-test="checklist">
    <div class="check__head">
      <h3 class="check__title">{{ t('slate.checklist.title') }}</h3>
      <span class="check__progress" data-test="checklist-progress">{{
        t('slate.checklist.progress', {
          done: project.checklist.done,
          total: project.checklist.total,
          percent,
        })
      }}</span>
    </div>
    <div class="check__phases">
      <section
        v-for="phase in phases"
        :key="phase.phase"
        class="check__phase"
        :data-test="`check-phase-${phase.phase}`"
      >
        <h4 class="check__phase-head">
          <button
            type="button"
            class="check__toggle"
            :aria-expanded="open.has(phase.phase)"
            :aria-controls="`${id}-${phase.phase}`"
            :data-test="`check-phase-toggle-${phase.phase}`"
            @click="flip(phase.phase)"
          >
            <span class="check__phase-name">{{ labels.phase(phase.phase) }}</span>
            <span class="check__count" aria-hidden="true"
              >{{ phase.done }}/{{ phase.items.length }}</span
            >
            <span class="visually-hidden">{{
              t('slate.checklist.phaseDone', { done: phase.done, total: phase.items.length })
            }}</span>
            <PmIcon
              :icon="ChevronDown"
              size="sm"
              class="check__chevron"
              :class="{ 'check__chevron--open': open.has(phase.phase) }"
            />
          </button>
        </h4>
        <ul v-show="open.has(phase.phase)" :id="`${id}-${phase.phase}`" class="check__items">
          <li v-for="key in phase.items" :key="key" class="check__item">
            <label class="check__label" :class="{ 'check__label--done': ticked.has(key) }">
              <input
                type="checkbox"
                class="check__box"
                :checked="ticked.has(key)"
                :disabled="!project.can.update || busy === key"
                :data-test="`check-${key}`"
                @change="toggle(key, ($event.target as HTMLInputElement).checked)"
              />
              <span>{{ labels.checklistItem(key) }}</span>
            </label>
            <span v-if="ticked.get(key)" class="check__who" :data-test="`check-who-${key}`">{{
              t('slate.checklist.doneBy', {
                name: ticked.get(key)?.doneBy?.name ?? t('slate.comments.deletedUser'),
                date: ticked.get(key)?.doneAt
                  ? shortDate(ticked.get(key)?.doneAt ?? '', locale)
                  : '',
              })
            }}</span>
          </li>
        </ul>
      </section>
    </div>
  </section>
</template>

<style scoped>
.check {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
/* CH-001 Pedram's look F2: the H4 title of "Details" and "The concept"; the count as a caption. */
.check__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--sp-3);
}
.check__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.check__progress {
  color: var(--text3);
  font-size: var(--fs-xs);
  font-variant-numeric: tabular-nums;
}
.check__phases {
  display: grid;
}
.check__phase {
  border-top: var(--hairline) solid var(--border);
}
.check__phase-head {
  margin: 0;
  font: inherit;
}
.check__toggle {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  width: 100%;
  padding: var(--sp-3) 0;
  border: 0;
  background: transparent;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-align: left;
  cursor: pointer;
}
.check__toggle:focus-visible {
  border-radius: var(--r-sm);
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
.check__phase-name {
  flex: 1;
  min-width: 0;
}
.check__count {
  color: var(--text3);
  font-size: var(--fs-xs);
  font-variant-numeric: tabular-nums;
}
.check__chevron {
  flex: none;
  color: var(--text3);
  transition: transform var(--t-fast) ease;
}
.check__chevron--open {
  transform: rotate(180deg);
}
@media (prefers-reduced-motion: reduce) {
  .check__chevron {
    transition: none;
  }
}
.check__items {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0 0 var(--sp-4);
  list-style: none;
}
.check__label {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-3);
  color: var(--text);
  font-size: var(--fs-md);
}
.check__label--done span {
  color: var(--text2);
  text-decoration: line-through;
}
.check__box {
  accent-color: var(--red);
}
.check__who {
  display: block;
  margin-left: var(--sp-7);
  color: var(--text3);
  font-size: var(--fs-2xs);
}
</style>
