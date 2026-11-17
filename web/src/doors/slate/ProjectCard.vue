<script setup lang="ts">
import { computed } from 'vue'
import { MoreHorizontal } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResource } from '@/api/generated/prodmee'
import { PmButton, PmMenu, type MenuItem } from '@/shared/design-system'
import PeopleStack from './PeopleStack.vue'
import { useSlateLabels } from './labels'

/*
 * A card on the board (prototype cardHTML, 1694-1715). P2-02 half 2 walk G3, after Pedram's
 * inspiration: line 1 the format (· genre) in small caps with "Coprod" beside it, and on a shared
 * project the owner company's name under it; the title, bold, up to two lines; the tagline (else
 * logline), up to two lines, muted; one row with the people (four avatars and "+N") on the left and
 * the budget on the right (CI fix: when they do not fit, at any font width, the budget moves to its
 * own line, right-aligned; nothing is clipped or overlaps); and once a checklist item is done a full-width bar with
 * the percentage at its right. On a narrow card (220 px, then 180 px) container queries tighten
 * the padding, the avatars and the budget so nothing is clipped. Externals and read-only partners get the same
 * card with what they may see. The card is a link to the project. Moving: drag it (desktop), Space
 * then arrows (keyboard, handled by the board), or the ⋯ menu (every device; the only way on a
 * phone, P11 = A). P2-03: the cover as a strip at the top. A later chunk adds the shared-link icon.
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
    :class="{ 'card--picked': picked, 'card--movable': canMove }"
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
      <img
        v-if="project.cover"
        :src="project.cover.card"
        alt=""
        class="card__cover"
        loading="lazy"
        data-test="card-cover"
      />
      <span v-if="kind || project.coprod || project.sharedBy" class="card__head">
        <span v-if="kind || project.coprod" class="card__top">
          <span v-if="kind" class="card__kind mono" data-test="card-kind">{{ kind }}</span>
          <span v-if="project.coprod" class="card__coprod mono" data-test="card-coprod">{{
            t('partners.coprod')
          }}</span>
        </span>
        <span v-if="project.sharedBy" class="card__owner mono" data-test="card-owner">{{
          project.sharedBy.name
        }}</span>
      </span>
      <span class="card__title" data-test="card-title">{{ project.title }}</span>
      <span v-if="hook" class="card__hook" data-test="card-hook">{{ hook }}</span>
      <span
        v-if="project.peopleCount > 0 || project.budgetTier"
        class="card__row"
        data-test="card-row"
      >
        <PeopleStack :people="project.people" :count="project.peopleCount" />
        <span v-if="project.budgetTier" class="card__budget mono" data-test="card-budget">{{
          labels.budget(project.budgetTier)
        }}</span>
      </span>
      <span v-if="project.checklist.done > 0" class="card__progress" data-test="card-progress">
        <span class="card__bar"
          ><span class="card__fill" :style="{ '--pm-fill': `${progress}%` }"
        /></span>
        <span class="card__pct mono">{{ progress }}%</span>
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
  container: card / inline-size;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-lg);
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
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  min-width: 0;
  padding: var(--sp-6) var(--sp-6) var(--sp-5);
  border-radius: var(--r-lg);
  color: inherit;
  text-decoration: none;
}
/* The ⋯ button sits over the top right corner: the first line keeps clear of it. */
.card--movable .card__link > :first-child {
  padding-right: var(--sp-8);
}
.card__link:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
.card__link[draggable='true'] {
  cursor: grab;
}
/*
 * P2-03 (D8): the cover strip, 16:7 like the card variant (640 × 280), inside the card's padding.
 * Walk fix W2: its lower edge fades into the card body (a mask, so it fades into the card's own
 * colour, hover included) instead of a hard cut.
 */
.card__cover {
  display: block;
  width: 100%;
  aspect-ratio: 16 / 7;
  border-radius: var(--r-md) var(--r-md) 0 0;
  object-fit: cover;
  /* A mask reads only alpha: any opaque token works. */
  mask-image: linear-gradient(to bottom, var(--card) 45%, transparent 100%);
}
.card--movable .card__link > .card__cover:first-child {
  padding-right: 0;
}
.card__head {
  display: grid;
  gap: var(--sp-1);
  min-width: 0;
}
.card__top {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
}
.card__kind {
  min-width: 0;
  overflow: hidden;
  color: var(--text3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
  text-overflow: ellipsis;
  text-transform: uppercase;
  white-space: nowrap;
}
.card__coprod {
  flex: none;
  padding: 0 var(--sp-1);
  border: var(--hairline) solid var(--info);
  border-radius: var(--r-sm);
  color: var(--info);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.card__owner {
  overflow: hidden;
  color: var(--text2);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-overflow: ellipsis;
  text-transform: uppercase;
  white-space: nowrap;
}
.card__title,
.card__hook {
  display: -webkit-box;
  overflow: hidden;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
.card__title {
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
  line-height: var(--lh-tight);
}
.card__hook {
  color: var(--text2);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
}
.card__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-1) var(--sp-3);
  min-width: 0;
  margin-top: var(--sp-2);
}
.card__row > :first-child {
  flex: none;
}
.card__budget {
  flex: none;
  margin-left: auto;
  color: var(--red-text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
  white-space: nowrap;
}
.card__progress {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  margin-top: var(--sp-2);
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
  background: var(--red);
}
.card__pct {
  flex: none;
  color: var(--text3);
  font-size: var(--fs-xs);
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
/*
 * Narrow cards (walk G3): from 220 px, tighter side padding and a smaller budget; from 180 px (the
 * column at --board-col-min), avatars a little closer and the budget smaller again, so four avatars,
 * "+NN" and the widest budget ($10–20M) usually stay on one line; the row's wrap is the guarantee.
 */
@container card (max-width: 220px) {
  .card__link {
    padding-right: var(--sp-4);
    padding-left: var(--sp-4);
  }
  .card__row {
    gap: var(--sp-2);
  }
  .card__budget {
    font-size: var(--fs-sm);
  }
}
@container card (max-width: 180px) {
  .card__row {
    gap: var(--sp-1);
  }
  .card .card__row :deep(.pm-avatar + .pm-avatar) {
    margin-left: calc(var(--sp-3) * -1);
  }
  .card .card__row :deep(.stack__more) {
    margin-left: var(--sp-0);
  }
  .card__budget {
    font-size: var(--fs-xs);
  }
}
</style>
