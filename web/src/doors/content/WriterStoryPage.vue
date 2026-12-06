<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { ChevronLeft, Pencil } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1MeOffersIndex,
  v1MeStoriesPublish,
  v1MeStoriesShow,
  v1MeStoriesWithdraw,
  type OfferResource,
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
import { useIsPhone } from '@/shared/layout/useIsPhone'
import AccessRequests from './AccessRequests.vue'
import OfferList from './OfferList.vue'
import StageMeter from './StageMeter.vue'
import StoryFields from './StoryFields.vue'
import StoryMaterials from './StoryMaterials.vue'
import { PUBLISHED, storyStatusKey, useContentLabels } from './content'

/*
 * P4: a story as its writer sees it (prototype openWStory, N5169–5187): the fields, the meter, the
 * materials with their Public/Gated state; Edit, Publish (a draft, or a story the writer withdrew)
 * and Withdraw (confirmed) for a published one. A story Prodmee unpublished shows the reason and no
 * Edit or Publish.
 * Run 2: the access requests (Grant, Decline, Revoke), "n companies interested" and the offers on
 * this story (a banner when some wait for the writer, the rows opening their rooms). W1: "Back to My
 * content", where the project page has "Back to board".
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const labels = useContentLabels()
const isPhone = useIsPhone()
const back = computed(() => ({ label: t('content.story.backToMine'), to: { name: 'write' } }))
const offers = ref<OfferResource[]>([])
const waiting = computed(() => offers.value.filter((o) => o.yourTurn).length)
async function loadOffers(): Promise<void> {
  const response = await v1MeOffersIndex({ story: id.value })
  offers.value = response.status === 200 ? response.data.data : []
}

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
onMounted(loadOffers)
watch(id, loadOffers)
/** After an answer to a request, the interest count may change. */
async function refreshStory(): Promise<void> {
  const response = await v1MeStoriesShow(id.value)
  if (response.status === 200) story.value = response.data.data
}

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
      <template #actions>
        <PmButton
          :icon="ChevronLeft"
          :to="back.to"
          :icon-only="isPhone"
          :label="isPhone ? back.label : undefined"
          data-test="story-back"
          >{{ isPhone ? '' : back.label }}</PmButton
        >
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
      <PmNotice v-if="waiting > 0" tone="warn" data-test="story-offers-waiting">
        {{ t('content.deals.storyOffers.waiting', { count: waiting }, waiting) }}
        <RouterLink :to="{ name: 'write-offers' }" data-test="story-offers-review">{{
          t('content.deals.storyOffers.review')
        }}</RouterLink>
      </PmNotice>
      <PmCard>
        <p class="wstory__line">{{ labels.line(story) }}</p>
        <StoryFields :story="story" />
        <h2 class="wstory__label">{{ t('content.story.productionStatus') }}</h2>
        <StageMeter :stage="story.productionStage" :percent="story.stagePercent" />
        <p class="wstory__interest" data-test="story-interest">
          {{ t('content.access.interest', { count: story.interest }, story.interest) }}
        </p>
      </PmCard>
      <PmCard>
        <StoryMaterials :story-id="story.id" :editable="false" />
      </PmCard>
      <PmCard>
        <AccessRequests :story-id="story.id" :title="story.title" @changed="refreshStory" />
      </PmCard>
      <PmCard v-if="offers.length > 0">
        <section class="wstory__offers" data-test="story-offers">
          <h2 class="wstory__section">{{ t('content.deals.storyOffers.title') }}</h2>
          <OfferList
            :offers="offers"
            side="writer"
            :to="(o) => ({ name: 'write-offer', params: { offerId: o.id } })"
          />
        </section>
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
.wstory__interest {
  margin: var(--sp-3) 0 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.wstory__offers {
  display: grid;
  gap: var(--sp-4);
}
.wstory__section {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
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
