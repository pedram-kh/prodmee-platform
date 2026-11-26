<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { ChevronLeft, ChevronRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { PublicProjectCardResource } from '@/api/generated/prodmee'
import { useSlateLabels } from '@/doors/slate/labels'
import { PmButton } from '@/shared/design-system'
import { useEdgeFade } from '@/shared/design-system/edgeFade'

/*
 * CH-003: the client showcase as a carousel (DESIGN-SYSTEM.md §11 "Client showcase"; not in the
 * prototype, added at Pedram's request). Our own Vue and CSS 3D: the cards are real links with real
 * text. The centre card faces the viewer; ±1 and ±2 stand aside, set back, turned and dimmed by a
 * dark layer. Every card is opaque, so a nearer card covers a further one (F1); further cards are
 * hidden and inert. Only the centre card is a card for the keyboard and screen readers: a side card
 * is a preview (aria-hidden, out of the tab order; a click centres it); the buttons and the small
 * cards name and reach every project. No loop, no automatic movement. Each card shows exactly what
 * the grid's card shows (cover, format · genre, title, tagline or logline) and opens the same page.
 */
const props = defineProps<{ projects: PublicProjectCardResource[]; token: string }>()

const { t } = useI18n()
const labels = useSlateLabels()

// F2: the centred project is kept in the address (?project=<id>, replaced), so Back and a reload
// open the carousel on it; an unknown id opens the first project.
const route = useRoute()
const router = useRouter()
const start = props.projects.findIndex((p) => p.id === route.query.project)
const index = ref(Math.max(start, 0))
watch(index, (i) => {
  const id = props.projects[i]?.id
  if (id && route.query.project !== id) {
    void router.replace({ query: { ...route.query, project: id } })
  }
})
const last = computed(() => props.projects.length - 1)
const many = computed(() => props.projects.length > 1)
const centre = computed(() => props.projects[index.value])

function eyebrow(card: PublicProjectCardResource): string {
  return [labels.format(card.format), labels.genre(card.genre)].filter(Boolean).join(' · ')
}

// Pedram's look L1: the landscape card shows the cover's hero (the large, uncropped variant); the
// glow and the small cards use the same image (one download each).
function cover(card: PublicProjectCardResource): Record<string, string> | undefined {
  return card.cover ? { '--pm-cover': `url(${JSON.stringify(card.cover.hero)})` } : undefined
}

/** Where a card stands: the centre, one or two to a side, or out of sight. */
function place(i: number): string {
  const offset = i - index.value
  if (offset === 0) return 'carousel__item--centre'
  if (Math.abs(offset) > 2)
    return offset < 0 ? 'carousel__item--gone-left' : 'carousel__item--gone-right'
  return `carousel__item--${offset < 0 ? 'left' : 'right'}-${Math.abs(offset)}`
}

/** No wrap: it stops at the first and the last project. */
function go(i: number): void {
  index.value = Math.min(Math.max(i, 0), last.value)
}

const root = ref<HTMLElement | null>(null)
const stage = ref<HTMLElement | null>(null)
const thumbs = ref<HTMLElement | null>(null)

// A side card's click brings it to the centre; only the centre card opens its page.
function onCardClick(event: MouseEvent, i: number, navigate: (e?: MouseEvent) => unknown): void {
  if (i !== index.value) {
    event.preventDefault()
    go(i)
    return
  }
  void navigate(event)
}

// The arrow keys move while focus is anywhere inside the carousel; a focused card hands its focus
// to the new centre card.
function onKey(event: KeyboardEvent): void {
  if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return
  if (!many.value) return
  event.preventDefault()
  const onCard = (event.target as HTMLElement | null)?.closest('[data-card]') !== null
  go(index.value + (event.key === 'ArrowLeft' ? -1 : 1))
  if (onCard) {
    void nextTick(() =>
      root.value?.querySelector<HTMLElement>('[data-card][tabindex="0"]')?.focus(),
    )
  }
}

// Drag or swipe sideways. A drag past a few pixels takes the pointer; the click it ends with is
// swallowed, so a drag never opens a project.
const dragX = ref(0)
const dragging = ref(false)
let pointer: number | null = null
let startX = 0
let swallowClick = false

function onPointerDown(event: PointerEvent): void {
  if (!many.value || (event.pointerType === 'mouse' && event.button !== 0)) return
  pointer = event.pointerId
  startX = event.clientX
  swallowClick = false
  dragX.value = 0
}

function onPointerMove(event: PointerEvent): void {
  if (event.pointerId !== pointer) return
  const dx = event.clientX - startX
  if (!dragging.value) {
    if (Math.abs(dx) < 8) return
    dragging.value = true
    stage.value?.setPointerCapture(event.pointerId)
  }
  // Past either end the card follows a third as far: there is nothing more that way.
  const pastEnd = (index.value === 0 && dx > 0) || (index.value === last.value && dx < 0)
  dragX.value = pastEnd ? dx / 3 : dx
}

function onPointerEnd(event: PointerEvent): void {
  if (event.pointerId !== pointer) return
  pointer = null
  if (dragging.value) {
    const card = stage.value?.querySelector<HTMLElement>('.carousel__item')
    const step = (card?.offsetWidth ?? 300) * 0.8
    const steps = Math.round(-dragX.value / step)
    const moved = steps !== 0 ? steps : Math.abs(dragX.value) > 40 ? -Math.sign(dragX.value) : 0
    if (event.type === 'pointerup') go(index.value + moved)
    swallowClick = true
  }
  dragging.value = false
  dragX.value = 0
}

function onClickCapture(event: MouseEvent): void {
  if (!swallowClick) return
  swallowClick = false
  event.preventDefault()
  event.stopPropagation()
}

// The small cards: the current one is scrolled into view; the row fades where it is cut.
const fade = useEdgeFade(() => thumbs.value)
watch(index, async () => {
  await nextTick()
  const row = thumbs.value
  const current = row?.querySelector<HTMLElement>('[aria-current="true"]')
  if (row && current) {
    const left = current.offsetLeft - (row.clientWidth - current.offsetWidth) / 2
    row.scrollLeft = Math.max(0, left)
  }
  fade.measure()
})
</script>

<template>
  <section
    ref="root"
    class="carousel"
    :class="{ 'carousel--one': !many }"
    :aria-label="t('publicShare.showcase.carousel')"
    data-test="public-showcase-carousel"
    :data-index="index"
    @keydown="onKey"
  >
    <div
      ref="stage"
      class="carousel__stage"
      :class="{ 'carousel__stage--dragging': dragging }"
      :style="{ '--pm-drag': `${dragX}px` }"
      @pointerdown="onPointerDown"
      @pointermove="onPointerMove"
      @pointerup="onPointerEnd"
      @pointercancel="onPointerEnd"
      @click.capture="onClickCapture"
    >
      <div class="carousel__glows" aria-hidden="true">
        <span
          v-for="(card, i) in projects"
          :key="card.id"
          class="carousel__glow"
          :class="{ 'carousel__glow--image': card.cover, 'carousel__glow--on': i === index }"
          :style="cover(card)"
        />
      </div>
      <ul class="carousel__track">
        <li
          v-for="(card, i) in projects"
          :key="card.id"
          class="carousel__item"
          :class="place(i)"
          :inert="Math.abs(i - index) > 2 || undefined"
          :data-test="`carousel-item-${card.id}`"
        >
          <RouterLink
            v-slot="{ href, navigate }"
            :to="{ name: 'public-showcase-project', params: { token, projectId: card.id } }"
            custom
          >
            <a
              :href="href"
              class="ccard"
              data-card
              draggable="false"
              :tabindex="i === index ? 0 : -1"
              :aria-hidden="i === index ? undefined : 'true'"
              :data-test="`public-card-${card.id}`"
              @click="onCardClick($event, i, navigate)"
            >
              <span
                class="ccard__cover"
                :class="{ 'ccard__cover--image': card.cover }"
                :style="cover(card)"
                aria-hidden="true"
              />
              <span class="ccard__eyebrow mono">{{ eyebrow(card) }}</span>
              <span class="ccard__title">{{ card.title }}</span>
              <span v-if="card.tagline || card.logline" class="ccard__hook">{{
                card.tagline ?? card.logline
              }}</span>
            </a>
          </RouterLink>
        </li>
      </ul>
      <template v-if="many">
        <PmButton
          class="carousel__nav carousel__nav--prev"
          :icon="ChevronLeft"
          icon-only
          :label="t('publicShare.showcase.previous')"
          :disabled="index === 0"
          data-test="carousel-prev"
          @click="go(index - 1)"
        />
        <PmButton
          class="carousel__nav carousel__nav--next"
          :icon="ChevronRight"
          icon-only
          :label="t('publicShare.showcase.next')"
          :disabled="index === last"
          data-test="carousel-next"
          @click="go(index + 1)"
        />
      </template>
    </div>

    <div v-if="many" class="carousel__foot">
      <ol
        ref="thumbs"
        class="carousel__thumbs"
        :class="fade.classes.value"
        :data-cut="fade.cut.value"
        :aria-label="t('publicShare.showcase.thumbs')"
        data-test="carousel-thumbs"
      >
        <li v-for="(card, i) in projects" :key="card.id">
          <button
            type="button"
            class="thumb"
            :class="{ 'thumb--image': card.cover }"
            :style="cover(card)"
            :aria-label="t('publicShare.showcase.goTo', { title: card.title })"
            :aria-current="i === index ? 'true' : undefined"
            :data-test="`carousel-thumb-${card.id}`"
            @click="go(i)"
          />
        </li>
      </ol>
      <p class="carousel__status" aria-live="polite" data-test="carousel-status">
        <span class="carousel__position mono">{{
          t('publicShare.showcase.position', { position: index + 1, total: projects.length })
        }}</span>
        <span class="carousel__current">{{ centre?.title }}</span>
      </p>
    </div>
  </section>
</template>

<style scoped>
.carousel {
  --pm-card-w: var(--carousel-card-w);
  --pm-shift-1: var(--carousel-shift-1);
  --pm-shift-2: var(--carousel-shift-2);

  display: grid;
  gap: var(--sp-6);
  overflow-x: clip;
}
.carousel__stage {
  position: relative;
  display: grid;
  justify-items: center;
  padding-block: var(--carousel-pad);
  touch-action: pan-y;
  user-select: none;
}
.carousel__stage--dragging {
  cursor: grabbing;
}
.carousel__glows {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  pointer-events: none;
}
.carousel__glow {
  grid-area: 1 / 1;
  width: var(--pm-card-w);
  aspect-ratio: var(--carousel-glow-ratio);
  border-radius: var(--r-xl);
  background: var(--red-glow2);
  filter: blur(var(--carousel-glow-blur));
  opacity: 0;
  transform: scale(var(--carousel-glow-scale));
  transition: opacity var(--t-carousel) var(--ease-carousel);
}
.carousel__glow--image {
  background: var(--pm-cover) center / cover no-repeat;
}
.carousel__glow--on {
  opacity: var(--carousel-glow-opacity);
}
.carousel__track {
  position: relative;
  display: grid;
  width: var(--pm-card-w);
  margin: 0;
  padding: 0;
  list-style: none;
  perspective: var(--carousel-perspective);
}
.carousel__item {
  --pm-shift: 0;
  --pm-depth: 0;
  --pm-turn: 0deg;
  --pm-dim: 0;
  --pm-opacity: 1;

  z-index: var(--z-carousel-centre);
  display: grid;
  grid-area: 1 / 1;
  opacity: var(--pm-opacity);
  transform: translateX(calc(var(--pm-card-w) * var(--pm-shift) + var(--pm-drag)))
    translateZ(var(--pm-depth)) rotateY(var(--pm-turn));
  transition:
    transform var(--t-carousel) var(--ease-carousel),
    opacity var(--t-carousel) var(--ease-carousel),
    visibility var(--t-carousel);
}
.carousel__stage--dragging .carousel__item {
  transition: none;
}
.carousel__item--left-1,
.carousel__item--right-1 {
  --pm-depth: var(--carousel-depth-1);
  --pm-dim: var(--carousel-dim-1);

  z-index: var(--z-carousel-near);
}
.carousel__item--left-1 {
  --pm-shift: calc(-1 * var(--pm-shift-1));
  --pm-turn: var(--carousel-turn-1);
}
.carousel__item--right-1 {
  --pm-shift: var(--pm-shift-1);
  --pm-turn: calc(-1 * var(--carousel-turn-1));
}
.carousel__item--left-2,
.carousel__item--right-2,
.carousel__item--gone-left,
.carousel__item--gone-right {
  --pm-depth: var(--carousel-depth-2);
  --pm-dim: var(--carousel-dim-2);

  z-index: var(--z-carousel-far);
}
.carousel__item--left-2,
.carousel__item--gone-left {
  --pm-shift: calc(-1 * var(--pm-shift-2));
  --pm-turn: var(--carousel-turn-2);
}
.carousel__item--right-2,
.carousel__item--gone-right {
  --pm-shift: var(--pm-shift-2);
  --pm-turn: calc(-1 * var(--carousel-turn-2));
}
/* Out of sight: never shown, never focusable (inert); the only cards ever transparent. */
.carousel__item--gone-left,
.carousel__item--gone-right {
  --pm-opacity: 0;

  z-index: 0;
  visibility: hidden;
}
.ccard {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: var(--sp-2);
  padding: 0 0 var(--sp-5);
  overflow: hidden;
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-top-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
  color: var(--text);
  text-decoration: none;
  cursor: pointer;
}
/* F1: the dark layer that dims a side card; the card itself stays opaque. */
.ccard::after {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: var(--bg);
  content: '';
  opacity: var(--pm-dim);
  pointer-events: none;
  transition: opacity var(--t-carousel) var(--ease-carousel);
}
.carousel__stage--dragging .ccard::after {
  transition: none;
}
.ccard:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.carousel__item--centre .ccard:hover {
  border-color: var(--border2);
  border-top-color: var(--red);
}
.ccard__cover {
  flex: none;
  width: 100%;
  aspect-ratio: var(--carousel-photo);
  background: linear-gradient(160deg, var(--card2), var(--surface));
}
.ccard__cover--image {
  background: var(--pm-cover) center / cover no-repeat;
}
.ccard__eyebrow,
.ccard__title,
.ccard__hook {
  padding: 0 var(--sp-5);
}
.ccard__eyebrow {
  margin-top: var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.ccard__title {
  font-size: var(--fs-xl);
  font-weight: var(--fw-heavy);
  line-height: var(--lh-tight);
}
.ccard__hook {
  color: var(--text2);
  font-size: var(--fs-sm);
  font-style: italic;
  line-height: var(--lh-body);
}
.carousel__nav {
  position: absolute;
  top: 50%;
  width: var(--carousel-nav);
  height: var(--carousel-nav);
  border-radius: var(--r-round);
  background: var(--card);
  transform: translateY(-50%);
}
.carousel__nav--prev {
  left: var(--sp-2);
}
.carousel__nav--next {
  right: var(--sp-2);
}
.carousel__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: var(--sp-4) var(--sp-6);
  min-width: 0;
}
.carousel__thumbs {
  position: relative;
  display: flex;
  flex: 0 1 auto;
  gap: var(--sp-2);
  min-width: 0;
  max-width: 100%;
  margin: 0;
  padding: var(--sp-1);
  overflow-x: auto;
  list-style: none;
}
.carousel__thumbs > li {
  flex: none;
}
.thumb {
  display: block;
  width: var(--carousel-thumb-w);
  height: var(--carousel-thumb-h);
  padding: 0;
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-sm);
  background: linear-gradient(160deg, var(--card2), var(--surface));
  cursor: pointer;
  opacity: var(--carousel-thumb-dim);
  transition:
    opacity var(--t-fast) ease,
    border-color var(--t-fast) ease;
}
.thumb--image {
  background: var(--pm-cover) center / cover no-repeat;
}
.thumb:hover {
  opacity: 1;
}
.thumb[aria-current='true'] {
  border: var(--bw-top-accent) solid var(--red);
  opacity: 1;
}
.thumb:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.carousel__status {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  text-align: center;
}
.carousel__position {
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.carousel__current {
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
@media (max-width: 760px) {
  .carousel {
    --pm-card-w: var(--carousel-card-w-phone);
    --pm-shift-1: var(--carousel-shift-1-phone);
    --pm-shift-2: var(--carousel-shift-2-phone);

    margin-inline: calc(-1 * var(--sp-4));
  }
  .carousel__stage {
    padding-bottom: calc(var(--carousel-nav) + var(--sp-5));
  }
  .carousel__nav {
    top: auto;
    bottom: 0;
    transform: none;
  }
  .carousel__nav--prev {
    left: var(--sp-4);
  }
  .carousel__nav--next {
    right: var(--sp-4);
  }
  .carousel__foot {
    padding-inline: var(--sp-4);
  }
}
@media (prefers-reduced-motion: reduce) {
  .carousel__item,
  .carousel__glow,
  .ccard::after,
  .thumb {
    transition: none;
  }
}
</style>
