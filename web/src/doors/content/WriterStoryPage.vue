<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Pencil } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1MeStoriesPublish,
  v1MeStoriesShow,
  v1MeStoriesWithdraw,
  type StoryResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmEmptyState,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import StageMeter from './StageMeter.vue'
import StoryFields from './StoryFields.vue'
import StoryMaterials from './StoryMaterials.vue'
import { PUBLISHED, storyStatusKey, useContentLabels } from './content'

/*
 * P4: a story as its writer sees it (prototype openWStory, N5169–5187): the fields, the meter, the
 * materials with their Public/Gated state; Edit, Publish (a draft, or a story the writer withdrew)
 * and Withdraw (confirmed) for a published one. A story Prodmee unpublished shows the reason and no
 * Edit or Publish.
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const labels = useContentLabels()

const story = ref<StoryResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
const busy = ref(false)
const refusal = ref<string | null>(null)
const id = computed(() => String(route.params.storyId ?? ''))

async function load(): Promise<void> {
  state.value = 'loading'
  const response = await v1MeStoriesShow(id.value)
  if (response.status !== 200) {
    state.value = (response.status as number) === 404 ? 'missing' : 'error'
    return
  }
  story.value = response.data.data
  state.value = 'ready'
}
onMounted(load)
watch(id, load)

const byProdmee = computed(() => story.value?.withdrawnByProdmee === true)
const canPublish = computed(
  () =>
    story.value !== null &&
    (story.value.status === 'draft' || (story.value.status === 'withdrawn' && !byProdmee.value)),
)
const canWithdraw = computed(() => story.value !== null && PUBLISHED.includes(story.value.status))
const canEdit = computed(() => story.value?.editable === true && !byProdmee.value)

async function publish(): Promise<void> {
  if (!story.value) return
  busy.value = true
  refusal.value = null
  const response = await v1MeStoriesPublish(story.value.id)
  busy.value = false
  if (response.status === 200) {
    story.value = response.data.data
    toast.show(t('content.editor.published', { title: story.value.title }), 'ok')
    return
  }
  refusal.value =
    response.status === 429 ? 'publish_limit' : (errorCode(response.data) ?? 'generic')
}

async function withdraw(): Promise<void> {
  if (!story.value) return
  const ok = await confirm({
    title: t('content.story.withdrawTitle'),
    message: t('content.story.withdrawText', { title: story.value.title }),
    confirmLabel: t('content.story.withdraw'),
    danger: true,
  })
  if (!ok) return
  busy.value = true
  refusal.value = null
  const response = await v1MeStoriesWithdraw(story.value.id)
  busy.value = false
  if (response.status === 200) {
    story.value = response.data.data
    toast.show(t('content.story.withdrawn', { title: story.value.title }), 'ok')
    return
  }
  refusal.value = errorCode(response.data) ?? 'generic'
}

const refusalText = computed(() => {
  switch (refusal.value) {
    case null:
      return ''
    case 'story_not_publishable':
      return t('content.editor.needsTitleLogline')
    case 'publish_limit':
      return t('content.editor.publishLimit')
    case 'story_not_editable':
    case 'story_not_published':
      return t(`content.errors.${refusal.value}`)
    default:
      return t('errors.generic')
  }
})

function edit(): void {
  if (story.value)
    void router.push({ name: 'write-story-edit', params: { storyId: story.value.id } })
}
</script>

<template>
  <div class="wstory">
    <PmPageHeader :title="story?.title ?? t('content.story.title')">
      <template v-if="story" #badge>
        <PmBadge :status="storyStatusKey(story)" data-test="story-status" />
      </template>
      <template v-if="story" #actions>
        <PmButton v-if="canWithdraw" :loading="busy" data-test="story-withdraw" @click="withdraw">{{
          t('content.story.withdraw')
        }}</PmButton>
        <PmButton
          v-if="canEdit"
          :variant="canPublish ? 'secondary' : 'primary'"
          :icon="Pencil"
          data-test="story-edit"
          @click="edit"
          >{{ t('content.story.edit') }}</PmButton
        >
        <PmButton
          v-if="canPublish"
          variant="primary"
          :loading="busy"
          data-test="story-publish"
          @click="publish"
          >{{ t('content.story.publish') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('content.story.notFound')"
      data-test="story-missing"
    >
      <PmButton :to="{ name: 'write' }">{{ t('content.story.backToMine') }}</PmButton>
    </PmEmptyState>
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.story.loadFailed')
    }}</PmNotice>
    <template v-else-if="story">
      <PmNotice v-if="byProdmee" tone="error" data-test="story-by-prodmee">
        <strong>{{ t('content.story.byProdmeeTitle') }}</strong>
        <span v-if="story.withdrawReason">
          {{ t('content.story.byProdmeeReason', { reason: story.withdrawReason }) }}</span
        >
        {{ t('content.story.byProdmeeNoEdit') }}
      </PmNotice>
      <PmNotice v-if="refusal" tone="error" role="alert" data-test="story-refusal">{{
        refusalText
      }}</PmNotice>
      <PmCard>
        <p class="wstory__line">{{ labels.line(story) }}</p>
        <StoryFields :story="story" />
        <h2 class="wstory__label">{{ t('content.story.productionStatus') }}</h2>
        <StageMeter :stage="story.productionStage" :percent="story.stagePercent" />
      </PmCard>
      <PmCard>
        <StoryMaterials :story-id="story.id" :editable="false" />
      </PmCard>
    </template>
  </div>
</template>

<style scoped>
.wstory {
  display: grid;
  gap: var(--sp-5);
}
.wstory__line {
  margin: 0 0 var(--sp-4);
  color: var(--red-text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
}
.wstory__label {
  margin: var(--sp-5) 0 var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
</style>
