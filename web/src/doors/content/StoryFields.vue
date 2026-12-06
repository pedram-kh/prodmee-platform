<script setup lang="ts">
import { useI18n } from 'vue-i18n'

/*
 * P4: a story's creative fields as the prototype's story pages show them (N5177–5183, N4932–4936):
 * the tagline, then logline, concept, and why now beside references. An empty field is left out.
 */
defineProps<{
  story: {
    tagline: string | null
    logline: string | null
    concept: string | null
    whyNow: string | null
    references: string | null
  }
}>()
const { t } = useI18n()
</script>

<template>
  <div class="fields">
    <p v-if="story.tagline" class="fields__tagline" data-test="story-tagline">
      {{ story.tagline }}
    </p>
    <section v-if="story.logline" class="fields__block">
      <h2 class="fields__label">{{ t('content.fields.logline') }}</h2>
      <p class="fields__text" data-test="story-logline">{{ story.logline }}</p>
    </section>
    <section v-if="story.concept" class="fields__block">
      <h2 class="fields__label">{{ t('content.fields.concept') }}</h2>
      <p class="fields__text">{{ story.concept }}</p>
    </section>
    <div v-if="story.whyNow || story.references" class="fields__two">
      <section v-if="story.whyNow" class="fields__block">
        <h2 class="fields__label">{{ t('content.fields.whyNow') }}</h2>
        <p class="fields__text">{{ story.whyNow }}</p>
      </section>
      <section v-if="story.references" class="fields__block">
        <h2 class="fields__label">{{ t('content.fields.references') }}</h2>
        <p class="fields__text">{{ story.references }}</p>
      </section>
    </div>
  </div>
</template>

<style scoped>
.fields {
  display: grid;
  gap: var(--sp-5);
}
.fields__tagline {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.fields__block {
  display: grid;
  gap: var(--sp-2);
}
.fields__label {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.fields__text {
  margin: 0;
  color: var(--text2);
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.fields__two {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-5);
}
@media (max-width: 760px) {
  .fields__two {
    grid-template-columns: 1fr;
  }
}
</style>
