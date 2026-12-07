<script setup lang="ts">
import { computed, onUnmounted, reactive, ref, watch } from 'vue'
import { BookOpen, SearchX } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1ContentStoriesIndex,
  type StoryCardResource,
  type V1ContentStoriesIndexParams,
} from '@/api/generated/prodmee'
import {
  PmButton,
  PmEmptyState,
  PmField,
  PmInput,
  PmNotice,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmTabs,
  type SelectOption,
  type Tab,
} from '@/shared/design-system'
import { useCompanyStore } from '@/shared/company/companyStore'
import { codeOptions } from '@/shared/profile/displayNames'
import FilterBar from '@/doors/slate/FilterBar.vue'
import MyOffers from './MyOffers.vue'
import StoryCard from './StoryCard.vue'
import { useContentCountsStore } from './contentCountsStore'
import {
  DISCOVER_KEYS,
  LANGUAGE_CODES,
  STAGES,
  discoverQuery,
  storyStatusKey,
  useContentLabels,
} from './content'

/*
 * P4: Discover, the Content marketplace in the Slate door (prototype ctDiscoverHTML, N4853–4899):
 * search (debounced, the server's full-text search over the public fields), the filters format,
 * genre and status as there, plus production stage and language (P5 = A), the card grid, "Load
 * more" by cursor (24 a page), and the empty and no-results states. The company's owners, admins
 * and members only: an external has no item, and the API refuses (Clearance Q5).
 * Run 2: the page has two tabs, Discover and My offers (N4843–4851, the tab in the address as
 * `?tab=offers`). W1: the search and the filters live in the address too, so a story's "Back to
 * Content" returns to them; W2: Clear and "N shown" beside the filters, the Slate board's FilterBar.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const company = useCompanyStore()
const labels = useContentLabels()
const counts = useContentCountsStore()

const tab = computed({
  get: () => (route.query['tab'] === 'offers' ? 'offers' : 'discover'),
  set: (value: string) =>
    void router.replace({
      query: { ...discoverQuery(route.query), ...(value === 'offers' ? { tab: 'offers' } : {}) },
    }),
})
const tabs = computed<Tab[]>(() => [
  { value: 'discover', label: t('content.deals.tabs.discover') },
  {
    value: 'offers',
    label: t('content.deals.tabs.offers'),
    ...(counts.company > 0 ? { count: counts.company } : {}),
  },
])

interface DiscoverFilters {
  q: string
  format: string
  genre: string
  status: string
  stage: string
  language: string
}
const EMPTY: DiscoverFilters = { q: '', format: '', genre: '', status: '', stage: '', language: '' }
const fromAddress = () => ({ ...EMPTY, ...discoverQuery(route.query) })
const filters = reactive<DiscoverFilters>(fromAddress())
const stories = ref<StoryCardResource[]>([])
const cursor = ref<string | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'refused'>('loading')
const more = ref(false)
let asked = 0

const internal = computed(() => company.active !== null && company.active.role !== 'external')

/** The request's query: only the filters that are set. */
function params(next: string | null): V1ContentStoriesIndexParams {
  const p: Record<string, string> = {}
  const q = filters.q.trim()
  if (q) p['q'] = q
  for (const key of ['format', 'genre', 'status', 'stage', 'language'] as const)
    if (filters[key]) p[key] = filters[key]
  if (next) p['cursor'] = next
  return p as V1ContentStoriesIndexParams
}

async function load(append = false): Promise<void> {
  if (!internal.value) {
    state.value = 'refused'
    return
  }
  const mine = ++asked
  if (append) more.value = true
  else state.value = 'loading'
  const response = await v1ContentStoriesIndex(params(append ? cursor.value : null))
  if (mine !== asked) return
  more.value = false
  if (response.status !== 200) {
    state.value = response.status === 403 ? 'refused' : 'error'
    return
  }
  stories.value = append ? [...stories.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.next_cursor
  state.value = 'ready'
}

// The search waits for a pause in typing; a filter applies at once.
let timer: ReturnType<typeof setTimeout> | undefined
watch(
  () => filters.q,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => void load(), 300)
  },
)
watch(
  () => [filters.format, filters.genre, filters.status, filters.stage, filters.language],
  () => void load(),
)
watch(
  () => [company.activeId, company.active?.role],
  () => void load(),
  { immediate: true },
)
onUnmounted(() => clearTimeout(timer))

// W1: the filters follow the address (a link, Back), and the address follows the filters.
watch(
  () => route.query,
  () => {
    const next = fromAddress()
    for (const key of DISCOVER_KEYS) if (filters[key] !== next[key]) filters[key] = next[key]
  },
)
watch(
  () => ({ ...filters }),
  (next) => {
    const query = { ...discoverQuery(next), ...(tab.value === 'offers' ? { tab: 'offers' } : {}) }
    if (JSON.stringify(query) !== JSON.stringify(route.query)) void router.replace({ query })
  },
)

const filtered = computed(
  () =>
    filters.q.trim() !== '' ||
    Boolean(filters.format || filters.genre || filters.status || filters.stage || filters.language),
)
function clear(): void {
  Object.assign(filters, EMPTY)
}

const any = (label: string): SelectOption => ({ value: '', label })
const formatOptions = computed(() => [
  any(t('content.discover.allFormats')),
  // P4 run 3 (V4): the visible options and those a published story still uses.
  ...labels.filterOptions('format'),
])
const genreOptions = computed(() => [
  any(t('content.discover.allGenres')),
  ...labels.filterOptions('genre'),
])
const statusOptions = computed(() => [
  any(t('content.discover.anyStatus')),
  ...['available', 'negotiating', 'optioned'].map((s) => ({
    value: s,
    label: t(`content.status.${s}`),
  })),
])
const stageOptions = computed(() => [
  any(t('content.discover.anyStage')),
  ...STAGES.map((s) => ({ value: s, label: labels.stage(s) })),
])
const languageOptions = computed(() => [
  any(t('content.discover.anyLanguage')),
  ...codeOptions('language', locale.value).filter((o) => LANGUAGE_CODES.includes(o.value)),
])
</script>

<template>
  <div class="discover">
    <PmPageHeader :title="t('content.discover.title')" />
    <PmEmptyState
      v-if="state === 'refused'"
      :icon="BookOpen"
      :title="t('content.discover.refused')"
      data-test="discover-refused"
    />
    <PmTabs v-else v-model="tab" :tabs="tabs" :label="t('content.deals.tabs.label')">
      <template #discover>
        <div class="discover__panel">
          <FilterBar
            class="discover__filters"
            :shown="stories.length"
            test-prefix="discover-filters"
            data-test="discover-filters"
            @clear="clear"
          >
            <PmField class="discover__search" :label="t('content.discover.search')">
              <PmInput
                v-model="filters.q"
                type="search"
                maxlength="200"
                :placeholder="t('content.discover.searchPlaceholder')"
                data-test="discover-search"
              />
            </PmField>
            <PmField :label="t('content.fields.format')">
              <PmSelect
                v-model="filters.format"
                :options="formatOptions"
                data-test="discover-format"
              />
            </PmField>
            <PmField :label="t('content.fields.genre')">
              <PmSelect
                v-model="filters.genre"
                :options="genreOptions"
                data-test="discover-genre"
              />
            </PmField>
            <PmField :label="t('content.discover.status')">
              <PmSelect
                v-model="filters.status"
                :options="statusOptions"
                data-test="discover-status"
              />
            </PmField>
            <PmField :label="t('content.fields.productionStage')">
              <PmSelect
                v-model="filters.stage"
                :options="stageOptions"
                data-test="discover-stage"
              />
            </PmField>
            <PmField :label="t('content.fields.language')">
              <PmSelect
                v-model="filters.language"
                :options="languageOptions"
                data-test="discover-language"
              />
            </PmField>
          </FilterBar>
          <PmSkeleton v-if="state === 'loading'" :lines="4" />
          <PmNotice v-else-if="state === 'error'" tone="error" data-test="discover-error">{{
            t('content.discover.loadFailed')
          }}</PmNotice>
          <PmEmptyState
            v-else-if="stories.length === 0 && filtered"
            :icon="SearchX"
            :title="t('content.discover.noResultsTitle')"
            :text="t('content.discover.noResultsText')"
            data-test="discover-no-results"
          >
            <PmButton data-test="discover-clear" @click="clear">{{
              t('content.discover.clear')
            }}</PmButton>
          </PmEmptyState>
          <PmEmptyState
            v-else-if="stories.length === 0"
            :icon="BookOpen"
            :title="t('content.discover.emptyTitle')"
            :text="t('content.discover.emptyText')"
            data-test="discover-empty"
          />
          <template v-else>
            <ul class="discover__grid" data-test="discover-grid">
              <li v-for="s in stories" :key="s.id">
                <StoryCard
                  :story="s"
                  :status="storyStatusKey(s)"
                  :pen-name="s.penName"
                  :to="{
                    name: 'content-story',
                    params: { storyId: s.id },
                    query: discoverQuery(filters),
                  }"
                />
              </li>
            </ul>
            <div v-if="cursor" class="discover__more">
              <PmButton :loading="more" data-test="discover-more" @click="load(true)">{{
                t('content.discover.loadMore')
              }}</PmButton>
            </div>
          </template>
        </div>
      </template>
      <template #offers>
        <MyOffers v-if="tab === 'offers'" />
      </template>
    </PmTabs>
  </div>
</template>

<style scoped>
.discover {
  display: grid;
  gap: var(--sp-5);
}
.discover__panel {
  display: grid;
  gap: var(--sp-5);
}
/* W2: the board's FilterBar (Clear and "N shown" at the end), with Discover's own grid of fields. */
.discover .discover__filters {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));
  gap: var(--sp-4);
  align-items: end;
}
.discover .discover__filters > :deep(.filters__clear) {
  justify-self: start;
}
.discover .discover__filters > :deep(.filters__shown) {
  align-self: center;
  justify-self: end;
}
.discover__search {
  grid-column: 1 / -1;
}
.discover__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: var(--sp-5);
  margin: 0;
  padding: 0;
  list-style: none;
}
.discover__grid > li {
  display: grid;
}
.discover__more {
  display: flex;
  justify-content: center;
}
</style>
