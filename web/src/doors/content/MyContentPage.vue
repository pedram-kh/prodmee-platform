<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { PenLine, Plus } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1MeStoriesIndex, type StoryResource } from '@/api/generated/prodmee'
import { PmButton, PmEmptyState, PmNotice, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import StoryCard from './StoryCard.vue'
import { storyStatusKey } from './content'

/*
 * P4: My content, the writer's stories (prototype wMyStoriesHTML, N5130–5154): the grid (status
 * pill, format, title, logline, the meter), newest first, "Submit content", and an empty state.
 * Draft and Withdrawn are added to the prototype's statuses (03 §9).
 */
const { t } = useI18n()
const stories = ref<StoryResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')

onMounted(async () => {
  const response = await v1MeStoriesIndex()
  if (response.status === 200) {
    stories.value = response.data.data
    state.value = 'ready'
  } else state.value = 'error'
})
</script>

<template>
  <div class="mine">
    <PmPageHeader
      :title="t('writer.myContent.title')"
      :count="state === 'ready' ? String(stories.length) : undefined"
    >
      <template #actions>
        <PmButton
          variant="primary"
          :icon="Plus"
          :to="{ name: 'write-new' }"
          data-test="write-submit"
          >{{ t('writer.myContent.submit') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="state === 'loading'" :lines="4" />
    <PmNotice v-else-if="state === 'error'" tone="error" data-test="mine-error">{{
      t('writer.myContent.loadFailed')
    }}</PmNotice>
    <PmEmptyState
      v-else-if="stories.length === 0"
      :icon="PenLine"
      :title="t('writer.myContent.emptyTitle')"
      :text="t('writer.myContent.emptyText')"
      data-test="mine-empty"
    />
    <ul v-else class="mine__grid" data-test="mine-grid">
      <li v-for="s in stories" :key="s.id">
        <StoryCard
          :story="s"
          :status="storyStatusKey(s)"
          :interest="s.interest"
          :to="{ name: 'write-story', params: { storyId: s.id } }"
        />
      </li>
    </ul>
  </div>
</template>

<style scoped>
.mine {
  display: grid;
  gap: var(--sp-5);
}
.mine__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: var(--sp-5);
  margin: 0;
  padding: 0;
  list-style: none;
}
.mine__grid > li {
  display: grid;
}
</style>
