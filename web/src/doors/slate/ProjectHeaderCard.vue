<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { useEdgeFade } from '@/shared/design-system/edgeFade'
import { useSlateLabels } from './labels'
import type { OnePagerFields } from './OnePager.vue'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import { useOnePagerParts } from './onePagerParts'

/*
 * The project page's header card (CH-001 part 5, DESIGN-SYSTEM.md §11): the cover as a large image
 * (the one-pager's hero, as today: `project-hero`, the cover darkened behind the text), the format
 * and genre, the title with the stage pill, the archived pill and the co-production line (#coline,
 * today's `project-coline` or `project-coprod`); under it the eight-stage bar (P2 = A: display only,
 * the current stage marked; moving stays on the board).
 */
const props = defineProps<{
  sheet: OnePagerFields
  stage: string
  stages: string[]
}>()
const { t } = useI18n()
const labels = useSlateLabels()
const { eyebrow } = useOnePagerParts(() => props.sheet)
const current = computed(() => props.stages.indexOf(props.stage))
// On a phone the bar scrolls sideways in its card: it takes focus so the keyboard can scroll it.
const isPhone = useIsPhone()
// CH-001 final polish 10: on a phone, where it is cut, the bar fades at the cut edge as the tab
// row does, and draws no scrollbar (edgeFade.ts).
const bar = ref<HTMLElement | null>(null)
const fade = useEdgeFade(() => bar.value)
</script>

<template>
  <section class="head" data-test="project-header">
    <div
      class="sheet__hero"
      :class="{ 'sheet__hero--cover': sheet.coverHero }"
      :style="
        sheet.coverHero ? { '--pm-cover': `url(${JSON.stringify(sheet.coverHero)})` } : undefined
      "
      data-test="project-hero"
    >
      <p v-if="eyebrow" class="head__eyebrow">{{ eyebrow }}</p>
      <div class="head__title-row">
        <h2 class="head__title">{{ sheet.title }}</h2>
        <span class="head__pill" :class="`head__pill--${stage}`" data-test="project-stage">
          <span class="head__dot" aria-hidden="true" />{{ labels.stage(stage) }}</span
        >
        <slot name="badges" />
      </div>
      <slot name="coline" />
    </div>
    <ol
      v-if="stages.length"
      ref="bar"
      class="head__stages"
      :class="fade.classes.value"
      :data-cut="fade.cut.value"
      :aria-label="t('slate.project.stageBar')"
      :tabindex="isPhone ? 0 : undefined"
      data-test="project-stage-bar"
    >
      <li
        v-for="(s, i) in stages"
        :key="s"
        class="head__step"
        :class="{ 'head__step--done': i < current, 'head__step--current': i === current }"
        :aria-current="i === current ? 'step' : undefined"
        :data-test="`stage-step-${s}`"
      >
        {{ labels.stage(s) }}
      </li>
    </ol>
  </section>
</template>

<style scoped>
.head {
  min-width: 0;
  overflow: hidden;
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-xl);
  background: var(--card);
}
.sheet__hero {
  display: grid;
  align-content: end;
  gap: var(--sp-3);
  min-height: var(--project-hero-min-h);
  padding: var(--sp-7);
  background: linear-gradient(160deg, var(--card2), var(--surface));
}
/*
 * P3 walk F1: a chip in the co-production slot ("Coprod") is sized to its word; as a grid item it
 * would stretch to the card's width.
 */
.sheet__hero > :deep(.pm-badge) {
  justify-self: start;
  width: fit-content;
}
/* P2-03 (D8): the cover behind the hero, darkened so the text reads. */
.sheet__hero--cover {
  min-height: calc(var(--project-hero-min-h) * 1.6);
  background:
    linear-gradient(to top, var(--scrim), transparent),
    var(--pm-cover) center / cover no-repeat;
}
.head__eyebrow {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.sheet__hero--cover .head__eyebrow {
  color: var(--white);
}
.head__title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-4);
}
.head__title {
  margin: 0;
  color: var(--white);
  font-size: var(--fs-display);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
  overflow-wrap: anywhere;
}
/* The stage as a pill, as on the board's columns: a 6px dot, the stage's name, its tone at 15 %. */
.head__pill {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  padding: var(--sp-1) var(--sp-3);
  border-radius: var(--r-pill);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.head__pill--idea {
  background: var(--stage-idea-tint);
  color: var(--stage-idea-text);
}
.head__pill--development {
  background: var(--stage-development-tint);
  color: var(--stage-development-text);
}
.head__pill--packaging {
  background: var(--stage-packaging-tint);
  color: var(--stage-packaging-text);
}
.head__pill--financing {
  background: var(--stage-financing-tint);
  color: var(--stage-financing-text);
}
.head__pill--preproduction {
  background: var(--stage-preproduction-tint);
  color: var(--stage-preproduction-text);
}
.head__pill--production {
  background: var(--stage-production-tint);
  color: var(--stage-production-text);
}
.head__pill--postproduction {
  background: var(--stage-postproduction-tint);
  color: var(--stage-postproduction-text);
}
.head__pill--delivered {
  background: var(--stage-delivered-tint);
  color: var(--stage-delivered-text);
}
/* The dot in the stage's own colour (the pill's text colour). */
.head__dot {
  width: var(--stage-dot);
  height: var(--stage-dot);
  flex: none;
  border-radius: var(--r-round);
  background: currentcolor;
}
/* The eight-stage bar: a 2px line over each stage's name; done and current in the accent. */
.head__stages {
  display: grid;
  grid-template-columns: repeat(8, minmax(0, 1fr));
  gap: var(--sp-2);
  margin: 0;
  padding: var(--sp-5) var(--sp-7);
  list-style: none;
}
.head__step {
  overflow: hidden;
  padding-top: var(--sp-3);
  border-top: var(--bw-top-accent) solid var(--border2);
  color: var(--text3);
  font-size: var(--fs-xs);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.head__step--done {
  border-top-color: var(--red2);
}
.head__step--current {
  border-top-color: var(--red);
  color: var(--text);
  font-weight: var(--fw-semibold);
}
@media (max-width: 760px) {
  .sheet__hero {
    padding: var(--sp-6);
  }
  .head__title {
    font-size: var(--fs-2xl);
  }
  /* On a phone the bar scrolls sideways in its card, never the page. */
  .head__stages {
    grid-template-columns: repeat(8, max-content);
    overflow-x: auto;
    padding: var(--sp-4) var(--sp-6);
  }
}
</style>
