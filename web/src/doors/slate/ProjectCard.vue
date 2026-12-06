<script setup lang="ts">
import { computed } from 'vue'
import { MoreHorizontal } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResource } from '@/api/generated/prodmee'
import { PmButton, PmMenu, type MenuItem } from '@/shared/design-system'
import GreenlightCardPill from '@/doors/greenlight/GreenlightCardPill.vue'
import PartnersMark from './PartnersMark.vue'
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
 *
 * CH-001 part 3 (docs/DESIGN-SYSTEM.md §11, Pedram's board): the system's card with a 2px accent line
 * on top; the cover flush to the card's edges; a label row (an accent dot, format and genre in the
 * accent, Coprod as a neutral chip, the ⋯ button as a round button at its right); the owner company;
 * the title; the hook; an inset strip with the people and the budget; the progress. Same fields,
 * order, data-tests and keyboard paths as before.
 *
 * P3 walk F7: the project's greenlight status, a pill under the label row (the project's own
 * company only: the API sends null otherwise). Nothing else moved.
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
// CH-009 F11d (DESIGN-SYSTEM §12): the tag that said "Coprod" (shared with a partner) now says the
// chosen production type: "Coprod" or "Service", nothing for Proprietary.
const productionTag = computed(() => labels.productionTag(props.project.productionType))
// CH-011 X9: a second mark, the partner icon, when a partner company is actively on the project.
const partnered = computed(() => props.project.partners.length > 0)
const hook = computed(() => props.project.tagline ?? props.project.logline ?? '')
const progress = computed(() =>
  Math.round((props.project.checklist.done / props.project.checklist.total) * 100),
)
const items = computed<MenuItem[]>(() =>
  // CH-007 F2: an archived card may go back to any stage, its own included; "archived" is the
  // board's Archived column, not a stage.
  props.stages
    .filter((s) => props.project.archivedAt !== null || s !== props.project.stage)
    .map((s) => ({
      key: s,
      label:
        s === 'archived'
          ? t('slate.board.archived.moveTo')
          : t('slate.board.moveTo', { stage: labels.stage(s) }),
    })),
)
</script>

<template>
  <article
    class="card"
    :class="{ 'card--picked': picked, 'card--movable': canMove, 'card--cover': !!project.cover }"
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
      <span
        v-if="kind || productionTag || partnered || project.sharedBy || project.greenlight"
        class="card__head"
      >
        <span v-if="kind || productionTag || partnered" class="card__top">
          <span v-if="kind" class="card__dot" aria-hidden="true" />
          <span v-if="kind" class="card__kind" data-test="card-kind">{{ kind }}</span>
          <span v-if="productionTag" class="card__coprod" data-test="card-coprod">{{
            productionTag
          }}</span>
          <PartnersMark v-if="partnered" :partners="project.partners" />
        </span>
        <span v-if="project.sharedBy" class="card__owner" data-test="card-owner">{{
          project.sharedBy.name
        }}</span>
        <GreenlightCardPill v-if="project.greenlight" :greenlight="project.greenlight" />
      </span>
      <span class="card__title" data-test="card-title">{{ project.title }}</span>
      <span v-if="hook" class="card__hook" data-test="card-hook">{{ hook }}</span>
      <span
        v-if="project.peopleCount > 0 || project.budgetTier"
        class="card__row"
        data-test="card-row"
      >
        <PeopleStack :people="project.people" :count="project.peopleCount" />
        <span v-if="project.budgetTier" class="card__budget" data-test="card-budget">{{
          labels.budget(project.budgetTier)
        }}</span>
      </span>
      <span v-if="project.checklist.done > 0" class="card__progress" data-test="card-progress">
        <span class="card__bar"
          ><span class="card__fill" :style="{ '--pm-fill': `${progress}%` }"
        /></span>
        <span class="card__pct">{{ progress }}%</span>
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
/*
 * CH-001 part 3: the card is the system's card (surface, 1px border, radius 10, no shadow) with a
 * 2px accent line on top. The link has no side padding so the cover is flush to the card's edges;
 * every other row is inset by its own margin, so each stays inside the link (e2e support.ts checks
 * it) and the link's children keep their order (partners.spec.ts).
 */
.card {
  position: relative;
  container: card / inline-size;
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-top-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
  transition: border-color var(--t-fast);
}
.card:hover {
  border-color: var(--border2);
  border-top-color: var(--red);
}
.card--picked,
.card--picked:hover {
  border-color: var(--red);
  box-shadow: var(--ring-1) var(--red);
}
.card__link {
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  min-width: 0;
  padding: 0 0 var(--sp-5);
  border-radius: var(--r-lg);
  color: inherit;
  text-decoration: none;
}
.card__link > :not(.card__cover) {
  margin-inline: var(--sp-5);
}
/* The first row under the cover (or at the top) keeps the card's top padding. */
.card__link > :first-child:not(.card__cover),
.card__cover + * {
  margin-top: var(--sp-5);
}
/* The ⋯ button sits at the right of the first row: that row keeps clear of it. */
.card--movable .card__link > :first-child:not(.card__cover),
.card--movable .card__cover + * {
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
 * P2-03 (D8): the cover, 16:7 like the card variant (640 × 280); CH-001: flush to the card's edges.
 * Walk fix W2 (Pedram) stays: its lower edge fades into the card body (a mask, so it fades into the
 * card's own colour, hover included) instead of a hard cut.
 */
.card__cover {
  display: block;
  width: 100%;
  aspect-ratio: 16 / 7;
  border-radius: calc(var(--r-lg) - var(--hairline)) calc(var(--r-lg) - var(--hairline)) 0 0;
  object-fit: cover;
  /* A mask reads only alpha: any opaque token works. */
  mask-image: linear-gradient(to bottom, var(--card) 45%, transparent 100%);
}
.card__head {
  display: grid;
  gap: var(--sp-1);
  min-width: 0;
}
.card__top {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
  min-height: var(--card-menu-size);
}
.card__dot {
  flex: none;
  width: var(--dot-sm);
  height: var(--dot-sm);
  border-radius: var(--r-round);
  background: var(--red);
}
.card__kind {
  min-width: 0;
  overflow: hidden;
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.card__coprod {
  flex: none;
  padding: 0 var(--sp-2);
  border-radius: var(--r);
  background: var(--card2);
  color: var(--text2);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-chip);
}
.card__owner {
  overflow: hidden;
  color: var(--text2);
  font-size: var(--fs-xs);
  text-overflow: ellipsis;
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
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.card__hook {
  color: var(--text2);
  font-size: var(--fs-xs);
  line-height: var(--lh-tight);
}
/* The inset strip: the people on the left, the budget on the right. */
.card__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-1) var(--sp-3);
  min-width: 0;
  padding: var(--sp-3) var(--sp-4);
  border-radius: var(--r-md);
  background: var(--card2);
}
.card__row > :first-child {
  flex: none;
}
.card__budget {
  flex: none;
  margin-left: auto;
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  white-space: nowrap;
}
.card__progress {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
}
.card__bar {
  flex: 1;
  height: var(--card-progress-h);
  overflow: hidden;
  border-radius: var(--r-pill);
  background: var(--border);
}
.card__fill {
  display: block;
  width: var(--pm-fill);
  height: 100%;
  background: var(--red);
}
.card__pct {
  flex: none;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.card__hint {
  margin: 0;
  padding: var(--sp-2) var(--sp-5) var(--sp-4);
  border-top: var(--hairline) solid var(--border);
  color: var(--text2);
  font-size: var(--fs-xs);
  line-height: var(--lh-body);
}
/*
 * The ⋯ button, a round 28px button on accent-subtle, at the right of the label row: under the
 * cover when there is one (the cover is the card's width × 7/16), else at the top.
 */
.card__menu {
  position: absolute;
  top: var(--sp-4);
  right: var(--sp-4);
}
.card--cover .card__menu {
  top: calc(100cqw * 7 / 16 + var(--sp-4));
}
.card__menu :deep(.pm-button) {
  width: var(--card-menu-size);
  min-width: var(--card-menu-size);
  height: var(--card-menu-size);
  min-height: var(--card-menu-size);
  border: 0;
  border-radius: var(--r-pill);
  background: var(--red-glow2);
  color: var(--red-text);
}
.card__menu :deep(.pm-button:hover:not(:disabled)) {
  background: var(--red-glow2);
  color: var(--text);
}
/*
 * Narrow cards (walk G3): from 220 px, tighter insets and a smaller budget; from 180 px, avatars a
 * little closer, so four avatars, "+NN" and the widest budget usually stay on one line; the row's
 * wrap is the guarantee.
 */
@container card (max-width: 220px) {
  .card__link > :not(.card__cover) {
    margin-inline: var(--sp-4);
  }
  .card__row {
    gap: var(--sp-2);
    padding-inline: var(--sp-3);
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
}
</style>
