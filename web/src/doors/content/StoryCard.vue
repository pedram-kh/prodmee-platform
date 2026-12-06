<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { PmBadge, type StatusKey } from '@/shared/design-system'
import StageMeter from './StageMeter.vue'
import { useContentLabels } from './content'

/*
 * P4: a story's card in My content and on Discover (prototype .st-card, N5145–5153, N4874–4884):
 * the status pill, format and genre, the title, the pen name (Discover), the logline and the
 * meter. The whole card is one link. The project card's look (DESIGN-SYSTEM §11): the card, its
 * 2px accent line on top. Run 2: in My content, the number of companies interested (N5150).
 */
defineProps<{
  story: {
    id: string
    title: string
    format: string
    genre: string | null
    logline: string | null
    productionStage: string
    stagePercent: number
  }
  status: StatusKey
  to: RouteLocationRaw
  penName?: string
  interest?: number
}>()
const labels = useContentLabels()
const { t } = useI18n()
</script>

<template>
  <article class="story" data-test="story-card" :data-story="story.id">
    <RouterLink :to="to" class="story__link">
      <span class="story__top">
        <PmBadge :status="status" data-test="story-status" />
      </span>
      <span class="story__kind">{{
        [labels.format(story.format), labels.genre(story.genre)].filter(Boolean).join(' · ')
      }}</span>
      <span class="story__title" data-test="story-title">{{ story.title }}</span>
      <span v-if="penName" class="story__writer" data-test="story-pen-name">{{ penName }}</span>
      <span v-if="story.logline" class="story__logline">{{ story.logline }}</span>
      <StageMeter :stage="story.productionStage" :percent="story.stagePercent" compact />
      <span v-if="interest !== undefined" class="story__interest" data-test="story-interest">{{
        t('content.access.interest', { count: interest }, interest)
      }}</span>
    </RouterLink>
  </article>
</template>

<style scoped>
.story {
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-top-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
  transition: border-color var(--t-fast);
}
.story:hover {
  border-color: var(--border2);
  border-top-color: var(--red);
}
.story__link {
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  height: 100%;
  min-width: 0;
  padding: var(--sp-5);
  border-radius: var(--r-lg);
  color: inherit;
  text-decoration: none;
}
.story__link:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
.story__top {
  display: flex;
}
.story__kind {
  overflow: hidden;
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.story__title {
  overflow-wrap: anywhere;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.story__writer {
  color: var(--text2);
  font-size: var(--fs-sm);
}
.story__interest {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.story__logline {
  display: -webkit-box;
  flex: 1;
  overflow: hidden;
  color: var(--text2);
  font-size: var(--fs-sm);
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
}
</style>
