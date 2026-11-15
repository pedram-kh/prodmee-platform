<script setup lang="ts">
import { computed } from 'vue'
import { MoreHorizontal } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResource } from '@/api/generated/prodmee'
import { PmButton, PmMenu, type MenuItem } from '@/shared/design-system'
import PeopleStack from './PeopleStack.vue'
import { useSlateLabels } from './labels'

/*
 * A card on the board (prototype cardHTML, 1694-1715): format and genre, title, tagline (else
 * logline, two lines), budget, and the checklist bar once an item is done. The card is a link to
 * the project. Moving: drag it (desktop), Space then arrows (keyboard, handled by the board), or
 * the ⋯ menu (every device; the only way on a phone, P11 = A). P2-02: the people on it (four
 * avatars and "+N"). Later chunks add the cover, "Coprod" and the shared-link icon.
 */
const props = defineProps<{
  project: ProjectResource
  stages: string[]
  canMove: boolean
  draggable: boolean
  picked: boolean
  /** Walk F7: the keys for moving, shown while the card has keyboard focus. */
  hint?: string
}>()
const emit = defineEmits<{
  move: [stage: string]
  dragstart: [event: DragEvent]
  dragend: []
  keydown: [event: KeyboardEvent]
  focus: [event: FocusEvent]
  blur: []
  pointerdown: []
}>()
const { t } = useI18n()
const labels = useSlateLabels()

const kind = computed(() =>
  [labels.format(props.project.format), labels.genre(props.project.genre)]
    .filter(Boolean)
    .join(' · '),
)
const hook = computed(() => props.project.tagline ?? props.project.logline ?? '')
const progress = computed(() =>
  Math.round((props.project.checklist.done / props.project.checklist.total) * 100),
)
const items = computed<MenuItem[]>(() =>
  props.stages
    .filter((s) => s !== props.project.stage)
    .map((s) => ({ key: s, label: t('slate.board.moveTo', { stage: labels.stage(s) }) })),
)
</script>

<template>
  <article
    class="card"
    :class="{ 'card--picked': picked }"
    :data-project="project.id"
    :data-test="`card-${project.id}`"
  >
    <RouterLink
      class="card__link"
      :to="{ name: 'project', params: { projectId: project.id } }"
      :draggable="draggable ? 'true' : 'false'"
      :aria-describedby="canMove ? 'board-instructions' : undefined"
      data-test="card-link"
      @dragstart="emit('dragstart', $event)"
      @dragend="emit('dragend')"
      @keydown="emit('keydown', $event)"
      @focus="emit('focus', $event)"
      @blur="emit('blur')"
      @pointerdown="emit('pointerdown')"
    >
      <span v-if="kind || project.coprod" class="card__kind mono"
        >{{ kind
        }}<span v-if="project.coprod" class="card__coprod" data-test="card-coprod">{{
          t('partners.coprod')
        }}</span></span
      >
      <span v-if="project.sharedBy" class="card__owner mono" data-test="card-owner">{{
        project.sharedBy.name
      }}</span>
      <span class="card__title">{{ project.title }}</span>
      <span v-if="hook" class="card__hook">{{ hook }}</span>
      <span class="card__foot">
        <span v-if="project.budgetTier" class="card__budget mono">{{
          labels.budget(project.budgetTier)
        }}</span>
        <PeopleStack :people="project.people" :count="project.peopleCount" />
        <span v-if="project.checklist.done > 0" class="card__progress" data-test="card-progress">
          <span class="card__bar"
            ><span class="card__fill" :style="{ '--pm-fill': `${progress}%` }"
          /></span>
          <span class="mono">{{ progress }}%</span>
        </span>
      </span>
    </RouterLink>
    <!-- Walk F7: visible for sighted keyboard users; screen readers get #board-instructions. -->
    <p v-if="hint" class="card__hint" aria-hidden="true" data-test="card-hint">{{ hint }}</p>
    <div v-if="canMove" class="card__menu">
      <PmMenu
        :items="items"
        :heading="t('slate.board.moveHeading')"
        align="end"
        @select="emit('move', $event)"
      >
        <template #trigger>
          <PmButton
            size="sm"
            variant="ghost"
            :icon="MoreHorizontal"
            icon-only
            :label="t('slate.board.move', { title: project.title })"
            data-test="card-move"
          />
        </template>
      </PmMenu>
    </div>
  </article>
</template>

<style scoped>
.card {
  position: relative;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
  transition: border-color var(--t-fast);
}
.card:hover {
  border-color: var(--red-line);
}
.card--picked {
  border-color: var(--red);
  box-shadow: var(--ring-1) var(--red);
}
.card__link {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-5);
  padding-right: var(--sp-8);
  border-radius: var(--r-md);
  color: inherit;
  text-decoration: none;
}
.card__link:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
.card__link[draggable='true'] {
  cursor: grab;
}
.card__kind {
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.card__title {
  color: var(--text);
  font-size: var(--fs-input);
  font-weight: var(--fw-bold);
  line-height: var(--lh-tight);
}
.card__hook {
  display: -webkit-box;
  overflow: hidden;
  color: var(--text2);
  font-size: var(--fs-sm);
  line-height: var(--lh-body);
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.card__coprod {
  margin-left: var(--sp-2);
  padding: 0 var(--sp-1);
  border: var(--hairline) solid var(--info);
  border-radius: var(--r-sm);
  color: var(--info);
}
.card__owner {
  color: var(--text2);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.card__foot {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  color: var(--text3);
  font-size: var(--fs-xs);
}
.card__foot:empty {
  display: none;
}
.card__budget {
  color: var(--red-text);
}
.card__progress {
  display: flex;
  flex: 1;
  align-items: center;
  gap: var(--sp-2);
}
.card__bar {
  flex: 1;
  height: var(--card-progress-h);
  overflow: hidden;
  border-radius: var(--r-pill);
  background: var(--border2);
}
.card__fill {
  display: block;
  width: var(--pm-fill);
  height: 100%;
  background: var(--ok);
}
.card__hint {
  margin: 0;
  padding: var(--sp-2) var(--sp-5) var(--sp-4);
  border-top: var(--hairline) solid var(--border2);
  color: var(--text2);
  font-size: var(--fs-xs);
  line-height: var(--lh-body);
}
.card__menu {
  position: absolute;
  top: var(--sp-2);
  right: var(--sp-2);
}
</style>
