<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmBadge } from '@/shared/design-system'
import type { OnePagerFields } from './OnePager.vue'
import { useOnePagerParts } from './onePagerParts'

/*
 * The project page's Overview tab (CH-001 part 5, DESIGN-SYSTEM.md §11): the one-pager's content
 * and the internal strip, as today, in two columns. The main column: the hook (tagline, else
 * logline, and the logline under it), the concept, why now, references, cast and talent, packaging,
 * then the internal notes (internal people only, marked Internal) and #main-end (the comments, P7).
 * The right panel (360, stacked under the main column when there is no room): Details (format,
 * genre, stage, language, episodes, territory, budget tier; the budget tier not for externals, as
 * today; no origin, P4 = A; CH-009 F11b: the production type under Budget, for the company and its
 * partners) and #side-end (the checklist in full, P5 = A, and the links).
 */
const props = defineProps<{
  sheet: OnePagerFields
  stage: string
  /** The budget tier's label; undefined hides the row (an external), '' shows a dash. */
  budget?: string
  /** CH-009 F11b: the production type's label; undefined hides the row (an external). */
  productionType?: string
  /** The internal notes; undefined hides the card (not internal), null shows a dash. */
  notes?: string | null
}>()
const { t } = useI18n()
const { references, details } = useOnePagerParts(() => props.sheet)
// The reference's order: format, genre, stage, language, episodes, territory, budget.
const rows = computed(() => {
  const at = (key: string) => details.value.filter((d) => d.key === key)
  return [
    ...at('format'),
    ...at('genre'),
    { key: 'stage', label: t('slate.project.sections.stage'), value: props.stage },
    ...at('language'),
    ...at('episodes'),
    ...at('territory'),
    ...(props.budget === undefined
      ? []
      : [{ key: 'budget', label: t('slate.project.sections.budget'), value: props.budget || '—' }]),
    ...(props.productionType === undefined
      ? []
      : [
          {
            key: 'productionType',
            label: t('slate.productionType.label'),
            value: props.productionType,
          },
        ]),
  ]
})
</script>

<template>
  <div class="overview" data-test="one-pager">
    <div class="overview__main">
      <section
        v-if="sheet.tagline || sheet.logline"
        class="overview__card overview__card--hook"
        data-test="project-hook"
      >
        <p class="overview__hook">{{ sheet.tagline ?? sheet.logline }}</p>
        <p v-if="sheet.tagline && sheet.logline" class="overview__text">{{ sheet.logline }}</p>
      </section>
      <section v-if="sheet.concept" class="overview__card">
        <h3 class="overview__label">{{ t('slate.project.sections.concept') }}</h3>
        <p class="overview__text">{{ sheet.concept }}</p>
      </section>
      <div v-if="sheet.whyNow || references.length" class="overview__pair">
        <section v-if="sheet.whyNow" class="overview__card">
          <h3 class="overview__label">{{ t('slate.project.sections.whyNow') }}</h3>
          <p class="overview__text">{{ sheet.whyNow }}</p>
        </section>
        <section v-if="references.length" class="overview__card">
          <h3 class="overview__label">{{ t('slate.project.sections.references') }}</h3>
          <ul class="overview__bullets">
            <li v-for="r in references" :key="r">{{ r }}</li>
          </ul>
        </section>
      </div>
      <div v-if="sheet.participants || sheet.packaging" class="overview__pair">
        <section v-if="sheet.participants" class="overview__card">
          <h3 class="overview__label">{{ t('slate.project.sections.cast') }}</h3>
          <p class="overview__text">{{ sheet.participants }}</p>
        </section>
        <section v-if="sheet.packaging" class="overview__card">
          <h3 class="overview__label">{{ t('slate.project.sections.packaging') }}</h3>
          <p class="overview__text">{{ sheet.packaging }}</p>
        </section>
      </div>
      <section v-if="notes !== undefined" class="overview__card" data-test="project-notes">
        <h3 class="overview__label overview__label--row">
          {{ t('slate.project.sections.notes') }}
          <PmBadge status="document.internal" />
        </h3>
        <p class="overview__text">{{ notes ?? '—' }}</p>
      </section>
      <slot name="main-end" />
    </div>
    <aside class="overview__side">
      <section class="overview__card" data-test="project-internal">
        <h3 class="overview__label">{{ t('slate.project.sections.details') }}</h3>
        <dl class="overview__details" data-test="project-details">
          <div v-for="row in rows" :key="row.key" :data-test="`detail-${row.key}`">
            <dt>{{ row.label }}</dt>
            <dd>{{ row.value }}</dd>
          </div>
        </dl>
      </section>
      <slot name="side-end" />
    </aside>
  </div>
</template>

<style scoped>
/* Two columns that wrap: the right panel goes under the main column when they no longer fit. */
.overview {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--sp-6);
}
.overview__main {
  display: grid;
  flex: 999 1 var(--overview-main-min);
  gap: var(--sp-6);
  min-width: 0;
}
.overview__side {
  display: grid;
  flex: 1 1 var(--overview-side-w);
  gap: var(--sp-6);
  min-width: 0;
}
.overview__card {
  display: grid;
  gap: var(--sp-3);
  min-width: 0;
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.overview__pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(var(--checklist-col-min), 1fr));
  gap: var(--sp-6);
}
.overview__hook {
  max-width: var(--measure);
  margin: 0;
  color: var(--white);
  font-size: var(--fs-xl);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.overview__label {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.overview__label--row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.overview__text {
  max-width: var(--measure);
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.overview__bullets {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  padding-left: var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-md);
}
.overview__details {
  display: grid;
  margin: 0;
}
.overview__details div {
  display: flex;
  justify-content: space-between;
  gap: var(--sp-4);
  padding: var(--sp-3) 0;
  border-top: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
}
.overview__details dt {
  color: var(--text3);
  font-size: var(--fs-sm);
}
.overview__details dd {
  margin: 0;
  color: var(--text);
  font-weight: var(--fw-medium);
  text-align: right;
  overflow-wrap: anywhere;
}
</style>
