<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Download, ExternalLink, FileText, Lock, Play } from '@lucide/vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1ContentStoriesDocumentsLink,
  v1ContentStoriesShow,
  type StoryDetailResource,
  type StoryDetailResourceMaterialsItem,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmEmptyState,
  PmIcon,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  useToast,
} from '@/shared/design-system'
import { useCompanyStore } from '@/shared/company/companyStore'
import StageMeter from './StageMeter.vue'
import StoryFields from './StoryFields.vue'
import { fileSize, openLink, storyStatusKey, useContentLabels } from './content'

/*
 * P4: a published story as a producer's internal person sees it (prototype openCtStory,
 * N4921–4943): the fields, the meter, the writer's pen name and representation, and the materials:
 * an unlocked one opens in a new tab through a 60-second link (a video plays from its link) or
 * downloads; a gated one shows its lock ("the writer shares it on request"; asking is run 2).
 */
const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()
const company = useCompanyStore()
const labels = useContentLabels()

const story = ref<StoryDetailResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'refused' | 'error'>('loading')
const id = computed(() => String(route.params.storyId ?? ''))

async function load(): Promise<void> {
  state.value = 'loading'
  const response = await v1ContentStoriesShow(id.value)
  if (response.status === 200) {
    story.value = response.data.data
    state.value = 'ready'
    return
  }
  state.value = response.status === 404 ? 'missing' : response.status === 403 ? 'refused' : 'error'
}
onMounted(load)
watch(id, load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void load()
  },
)

/** The API sends a boolean; the generated type says string. */
const unlocked = (m: StoryDetailResourceMaterialsItem) => m.unlocked

async function open(m: StoryDetailResourceMaterialsItem, download: boolean): Promise<void> {
  if (!story.value) return
  const response = await v1ContentStoriesDocumentsLink(
    story.value.id,
    m.id,
    download ? { download: true } : undefined,
  )
  if (response.status !== 200) {
    toast.show(
      errorCode(response.data) === 'material_locked'
        ? t('content.errors.material_locked')
        : t('content.materials.openFailed'),
      'error',
    )
    await load()
    return
  }
  openLink(response.data.data.url, download)
}

function meta(m: StoryDetailResourceMaterialsItem): string {
  return [
    labels.kind(m.kind),
    fileSize(m.sizeBytes, locale.value),
    m.pages ? t('documents.pages', { count: m.pages }, m.pages) : null,
  ]
    .filter(Boolean)
    .join(' · ')
}
</script>

<template>
  <div class="pstory">
    <PmPageHeader :title="story?.title ?? t('content.story.title')">
      <template v-if="story" #badge>
        <PmBadge :status="storyStatusKey(story)" data-test="story-status" />
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('content.story.notFound')"
      :text="t('content.story.notFoundProducer')"
      data-test="story-missing"
    >
      <PmButton :to="{ name: 'content' }">{{ t('content.story.backToDiscover') }}</PmButton>
    </PmEmptyState>
    <PmEmptyState
      v-else-if="state === 'refused'"
      :title="t('content.discover.refused')"
      data-test="story-refused"
    />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.story.loadFailed')
    }}</PmNotice>
    <template v-else-if="story">
      <PmCard>
        <p class="pstory__line">{{ labels.line(story) }}</p>
        <div class="pstory__writer">
          <span class="pstory__label">{{ t('content.story.writer') }}</span>
          <span class="pstory__pen" data-test="story-pen-name">{{ story.penName }}</span>
          <span v-if="story.representation" class="pstory__rep" data-test="story-representation">{{
            t('content.story.representedBy', { representation: story.representation })
          }}</span>
        </div>
        <StoryFields :story="story" />
        <h2 class="pstory__label pstory__label--section">
          {{ t('content.story.productionStatus') }}
        </h2>
        <StageMeter :stage="story.productionStage" :percent="story.stagePercent" />
      </PmCard>
      <PmCard>
        <section class="pmats" data-test="producer-materials">
          <h2 class="pmats__title">
            {{ t('content.materials.title') }} · {{ story.materials.length }}
          </h2>
          <p v-if="story.materials.length === 0" class="pmats__empty">
            {{ t('content.materials.noneProducer') }}
          </p>
          <ul v-else class="pmats__list">
            <li
              v-for="m in story.materials"
              :key="m.id"
              class="pmats__row"
              data-test="producer-material"
              :data-material="m.id"
            >
              <PmIcon
                :icon="unlocked(m) ? (m.kind === 'video' ? Play : FileText) : Lock"
                class="pmats__icon"
              />
              <div class="pmats__body">
                <span class="pmats__name" data-test="material-name">{{ m.name }}</span>
                <span class="pmats__meta">{{ meta(m) }}</span>
              </div>
              <template v-if="unlocked(m)">
                <PmBadge
                  :status="m.visibility === 'public' ? 'material.public' : 'material.unlocked'"
                  data-test="material-visibility-badge"
                />
                <PmButton
                  size="sm"
                  :icon="ExternalLink"
                  data-test="material-open"
                  :aria-label="t('content.materials.openNamed', { name: m.name })"
                  @click="open(m, false)"
                  >{{ t('content.materials.open') }}</PmButton
                >
                <PmButton
                  size="sm"
                  variant="ghost"
                  :icon="Download"
                  icon-only
                  :label="t('content.materials.downloadNamed', { name: m.name })"
                  data-test="material-download"
                  @click="open(m, true)"
                />
              </template>
              <span v-else class="pmats__locked" data-test="material-locked">{{
                t('content.materials.gatedLocked')
              }}</span>
            </li>
          </ul>
          <p class="pmats__note">
            <PmIcon :icon="Lock" size="sm" />
            <span>{{ t('content.materials.noteProducer') }}</span>
          </p>
        </section>
      </PmCard>
    </template>
  </div>
</template>

<style scoped>
.pstory {
  display: grid;
  gap: var(--sp-5);
}
.pstory__line {
  margin: 0 0 var(--sp-4);
  color: var(--red-text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
}
.pstory__writer {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: var(--sp-2) var(--sp-4);
  margin-bottom: var(--sp-5);
  padding: var(--sp-3) var(--sp-4);
  border-radius: var(--r);
  background: var(--card2);
}
.pstory__label {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.pstory__label--section {
  margin: var(--sp-5) 0 var(--sp-2);
}
.pstory__pen {
  font-weight: var(--fw-semibold);
}
.pstory__rep {
  color: var(--text2);
  font-size: var(--fs-sm);
}
.pmats {
  display: grid;
  gap: var(--sp-4);
}
.pmats__title {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.pmats__empty {
  margin: 0;
  color: var(--text2);
}
.pmats__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.pmats__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r);
  background: var(--card2);
}
.pmats__icon {
  color: var(--text3);
}
.pmats__body {
  display: grid;
  flex: 1 1 12rem;
  gap: var(--sp-1);
  min-width: 0;
}
.pmats__name {
  overflow-wrap: anywhere;
  font-weight: var(--fw-semibold);
}
.pmats__meta {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.pmats__locked {
  color: var(--text2);
  font-size: var(--fs-sm);
}
.pmats__note {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
