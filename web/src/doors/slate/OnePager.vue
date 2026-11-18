<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { useSlateLabels, type ChoiceLabel } from './labels'

/** The creative fields of a project's one-pager (P2-01; P2-04: also the client's page). */
export interface OnePagerFields {
  title: string
  format: ChoiceLabel | null
  genre: ChoiceLabel | null
  tagline: string | null
  logline: string | null
  concept: string | null
  whyNow: string | null
  references: string | null
  participants: string | null
  language: string | null
  episodes: string | null
  territory: string | null
  packaging: string | null
  coverHero: string | null
}

/*
 * The one-pager sheet (prototype onePagerHTML, 2476-2529): the hero (format, genre, title, the
 * cover behind it), the hook, concept, why now, references, cast and talent, format details and
 * packaging. The project page adds its stage badge (#eyebrow), the co-production line (#title) and
 * the internal strip (default slot); the client's page (P2-04, QA1 = A) adds nothing.
 */
const props = defineProps<{ sheet: OnePagerFields }>()
const { t } = useI18n()
const labels = useSlateLabels()

const references = computed(() =>
  (props.sheet.references ?? '')
    .split(/[,\n]/)
    .map((r) => r.trim())
    .filter(Boolean),
)
// Walk F6: each detail under its own name (the prototype's "Format" list showed the genre first).
const details = computed(() => {
  const p = props.sheet
  return [
    { key: 'format', label: t('slate.project.fields.format'), value: labels.format(p.format) },
    { key: 'genre', label: t('slate.project.fields.genre'), value: labels.genre(p.genre) },
    { key: 'language', label: t('slate.project.fields.language'), value: p.language ?? '' },
    { key: 'episodes', label: t('slate.project.fields.episodes'), value: p.episodes ?? '' },
    { key: 'territory', label: t('slate.project.fields.territory'), value: p.territory ?? '' },
  ].filter((d) => d.value !== '')
})
const eyebrow = computed(() =>
  [labels.format(props.sheet.format), labels.genre(props.sheet.genre)].filter(Boolean).join(' · '),
)
</script>

<template>
  <article class="sheet">
    <header
      class="sheet__hero"
      :class="{ 'sheet__hero--cover': sheet.coverHero }"
      :style="
        sheet.coverHero ? { '--pm-cover': `url(${JSON.stringify(sheet.coverHero)})` } : undefined
      "
      data-test="project-hero"
    >
      <p class="sheet__eyebrow mono">
        <span>{{ eyebrow }}</span>
        <slot name="eyebrow" />
      </p>
      <h2 class="sheet__title">{{ sheet.title }}</h2>
      <slot name="title" />
    </header>
    <div class="sheet__body">
      <blockquote v-if="sheet.tagline || sheet.logline" class="sheet__hook">
        {{ sheet.tagline ?? sheet.logline }}
      </blockquote>
      <p v-if="sheet.tagline && sheet.logline" class="sheet__logline">
        {{ sheet.logline }}
      </p>
      <section v-if="sheet.concept">
        <h3 class="sheet__label mono">{{ t('slate.project.sections.concept') }}</h3>
        <p class="sheet__text">{{ sheet.concept }}</p>
      </section>
      <div class="sheet__grid">
        <section v-if="sheet.whyNow">
          <h3 class="sheet__label mono">{{ t('slate.project.sections.whyNow') }}</h3>
          <p class="sheet__text">{{ sheet.whyNow }}</p>
        </section>
        <section v-if="references.length">
          <h3 class="sheet__label mono">{{ t('slate.project.sections.references') }}</h3>
          <ul class="sheet__bullets">
            <li v-for="r in references" :key="r">{{ r }}</li>
          </ul>
        </section>
        <section v-if="sheet.participants">
          <h3 class="sheet__label mono">{{ t('slate.project.sections.cast') }}</h3>
          <p class="sheet__text">{{ sheet.participants }}</p>
        </section>
        <section v-if="details.length">
          <h3 class="sheet__label mono">{{ t('slate.project.sections.details') }}</h3>
          <dl class="sheet__details" data-test="project-details">
            <div v-for="d in details" :key="d.key" :data-test="`detail-${d.key}`">
              <dt>{{ d.label }}</dt>
              <dd>{{ d.value }}</dd>
            </div>
          </dl>
        </section>
      </div>
      <section v-if="sheet.packaging" class="sheet__box">
        <h3 class="sheet__label mono">{{ t('slate.project.sections.packaging') }}</h3>
        <p class="sheet__text">{{ sheet.packaging }}</p>
      </section>
      <slot />
    </div>
  </article>
</template>

<style scoped>
.sheet {
  overflow: hidden;
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
}
.sheet__hero {
  display: grid;
  align-content: end;
  gap: var(--sp-3);
  min-height: var(--project-hero-min-h);
  padding: var(--sp-8);
  background: linear-gradient(160deg, var(--card2), var(--surface));
}
.sheet__eyebrow {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__title {
  margin: 0;
  color: var(--white);
  font-size: var(--fs-2xl);
  font-weight: var(--fw-heavy);
  line-height: var(--lh-tight);
}
.sheet__body {
  display: grid;
  gap: var(--sp-7);
  padding: var(--sp-8);
}
.sheet__hook {
  margin: 0;
  padding-left: var(--sp-5);
  border-left: var(--bw-accent) solid var(--red);
  color: var(--text);
  font-size: var(--fs-lg);
  font-style: italic;
  line-height: var(--lh-body);
}
.sheet__logline,
.sheet__text {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
  white-space: pre-wrap;
}
.sheet__label {
  margin: 0 0 var(--sp-3);
  color: var(--red-text);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-7);
}
.sheet__grid:empty {
  display: none;
}
.sheet__bullets {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  padding-left: var(--sp-5);
  color: var(--text);
  font-size: var(--fs-md);
}
.sheet__details {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
}
.sheet__details div {
  display: flex;
  gap: var(--sp-3);
  font-size: var(--fs-md);
}
.sheet__details dt {
  min-width: var(--detail-label-w);
  color: var(--text3);
}
.sheet__details dd {
  margin: 0;
  color: var(--text);
}
.sheet__box {
  margin: 0;
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--surface);
}
@media (max-width: 760px) {
  .sheet__hero,
  .sheet__body {
    padding: var(--sp-6);
  }
  .sheet__grid {
    grid-template-columns: 1fr;
  }
}
/* P2-03 (D8): the cover behind the hero, darkened so the title reads in both themes. */
.sheet__hero--cover {
  min-height: calc(var(--project-hero-min-h) * 1.4);
  background:
    linear-gradient(to top, var(--scrim), transparent),
    var(--pm-cover) center / cover no-repeat;
}
.sheet__hero--cover .sheet__title,
.sheet__hero--cover .sheet__eyebrow {
  color: var(--white);
}
</style>
