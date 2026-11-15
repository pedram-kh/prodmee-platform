<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsChecklist, type ProjectDetailResource } from '@/api/generated/prodmee'
import { useToast } from '@/shared/design-system'
import { shortDate } from '@/shared/time'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'

/*
 * The production checklist (prototype checklistBlock and toggleCheck, 3481-3527): 27 items in six
 * phases, collapsible, "x/27 · y%". Each tick sends the value wanted (never a flip) and shows who
 * ticked it and when (D7). Only those who may change the project tick.
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const emit = defineEmits<{ changed: [project: ProjectDetailResource] }>()
const { t, locale } = useI18n()
const toast = useToast()
const slate = useSlateStore()
const labels = useSlateLabels()
const busy = ref<string | null>(null)

const ticked = computed(() => new Map(props.project.checklist.items.map((i) => [i.key, i])))
const percent = computed(() =>
  Math.round((props.project.checklist.done / props.project.checklist.total) * 100),
)

async function toggle(key: string, done: boolean): Promise<void> {
  busy.value = key
  const response = await v1ProjectsChecklist(props.project.id, key, { done })
  busy.value = null
  if (response.status === 200) emit('changed', response.data.data)
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <details class="check" open data-test="checklist">
    <summary class="check__summary">
      <span class="check__title mono">{{ t('slate.checklist.title') }}</span>
      <span class="check__progress mono" data-test="checklist-progress">{{
        t('slate.checklist.progress', {
          done: project.checklist.done,
          total: project.checklist.total,
          percent,
        })
      }}</span>
    </summary>
    <div class="check__phases">
      <section v-for="phase in slate.meta?.checklist ?? []" :key="phase.phase" class="check__phase">
        <h3 class="check__phase-title mono">{{ labels.phase(phase.phase) }}</h3>
        <ul class="check__items">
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
            <span v-if="ticked.get(key)" class="check__who mono" :data-test="`check-who-${key}`">{{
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
  </details>
</template>

<style scoped>
.check {
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.check__summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
  cursor: pointer;
}
.check__title {
  color: var(--red-text);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.check__progress {
  color: var(--text2);
  font-size: var(--fs-xs);
}
.check__phases {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(var(--checklist-col-min), 1fr));
  gap: var(--sp-6);
  margin-top: var(--sp-5);
}
.check__phase-title {
  margin: 0 0 var(--sp-3);
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.check__items {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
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
