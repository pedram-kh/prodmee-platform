<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Link2Off } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { PublicShowcaseResource } from '@/api/generated/prodmee'
import { publicShowcase } from '@/api/publicFetch'
import { useSlateLabels } from '@/doors/slate/labels'
import LocaleSwitch from '@/shared/LocaleSwitch.vue'
import { PmButton, PmEmptyState, PmNotice, PmSkeleton } from '@/shared/design-system'
import ShowcaseCarousel from './ShowcaseCarousel.vue'

/*
 * A client's showcase page (P2-04; prototype 3982-4068): the company's name and logo, the title and
 * note, and each live project as a card (cover, format, genre, title, the hook) opening its own
 * page. Outside the shell; no person's token, no X-Company (C3). One "no longer available" (D-A4).
 * CH-003: two views. The carousel (default) and "Show all", the grid as before; the choice is kept
 * in the address (?view=all), replaced, not pushed. One project: a single card, no switch.
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const labels = useSlateLabels()

const page = ref<PublicShowcaseResource | null>(null)
const state = ref<'loading' | 'ready' | 'unavailable' | 'busy' | 'error'>('loading')
const token = computed(() => String(route.params.token ?? ''))

async function load(): Promise<void> {
  state.value = 'loading'
  const answer = await publicShowcase(token.value)
  page.value = answer.status === 200 ? answer.data : null
  state.value =
    answer.status === 200 && answer.data
      ? 'ready'
      : answer.status === 404
        ? 'unavailable'
        : answer.status === 429
          ? 'busy'
          : 'error'
}
onMounted(load)
watch(token, load)

const view = computed<'carousel' | 'all'>(() => (route.query.view === 'all' ? 'all' : 'carousel'))
const showAll = computed(() => view.value === 'all' && (page.value?.projects.length ?? 0) > 1)

function setView(next: 'carousel' | 'all'): void {
  if (next === view.value) return
  void router.replace({ query: { ...route.query, view: next === 'all' ? 'all' : undefined } })
}

function eyebrow(card: PublicShowcaseResource['projects'][number]): string {
  return [labels.format(card.format), labels.genre(card.genre)].filter(Boolean).join(' · ')
}
</script>

<template>
  <div class="public">
    <header class="public__bar">
      <div v-if="page" class="public__company" data-test="public-company">
        <img
          v-if="page.company.logo"
          class="public__logo"
          :src="page.company.logo.sm"
          alt=""
          width="32"
          height="32"
        />
        <span class="public__company-name">{{ page.company.name }}</span>
      </div>
      <span v-else />
      <LocaleSwitch />
    </header>

    <main class="public__main">
      <PmSkeleton v-if="state === 'loading'" :lines="8" />
      <PmEmptyState
        v-else-if="state === 'unavailable'"
        :icon="Link2Off"
        :title="t('publicShare.unavailable')"
        :text="t('publicShare.unavailableText')"
        data-test="public-unavailable"
      />
      <template v-else-if="state === 'busy' || state === 'error'">
        <PmNotice tone="error" data-test="public-error">{{
          state === 'busy' ? t('publicShare.busy') : t('publicShare.loadFailed')
        }}</PmNotice>
        <PmButton data-test="public-retry" @click="load">{{ t('publicShare.retry') }}</PmButton>
      </template>
      <template v-else-if="page">
        <div class="public__intro">
          <p class="public__shared mono">
            {{ t('publicShare.sharedBy', { company: page.company.name }) }}
          </p>
          <!-- Pedram's look L2: the view switch on the title's row, at the right (under it on phones). -->
          <div class="public__title-row">
            <h1 class="public__title">{{ page.title }}</h1>
            <div
              v-if="page.projects.length > 1"
              class="public__views"
              role="group"
              :aria-label="t('publicShare.showcase.view')"
              data-test="public-view-switch"
            >
              <button
                type="button"
                class="public__view"
                :aria-pressed="view === 'carousel'"
                data-test="public-view-carousel"
                @click="setView('carousel')"
              >
                {{ t('publicShare.showcase.viewCarousel') }}
              </button>
              <button
                type="button"
                class="public__view"
                :aria-pressed="view === 'all'"
                data-test="public-view-all"
                @click="setView('all')"
              >
                {{ t('publicShare.showcase.viewAll') }}
              </button>
            </div>
          </div>
          <p v-if="page.note" class="public__note">{{ page.note }}</p>
        </div>
        <ShowcaseCarousel v-if="!showAll" :key="token" :projects="page.projects" :token="token" />
        <ul v-else class="public__grid" data-test="public-showcase-projects">
          <li v-for="card in page.projects" :key="card.id">
            <RouterLink
              class="card"
              :to="{ name: 'public-showcase-project', params: { token, projectId: card.id } }"
              :data-test="`public-card-${card.id}`"
            >
              <span
                class="card__cover"
                :class="{ 'card__cover--image': card.cover }"
                :style="
                  card.cover
                    ? { '--pm-cover': `url(${JSON.stringify(card.cover.card)})` }
                    : undefined
                "
                aria-hidden="true"
              />
              <span class="card__eyebrow mono">{{ eyebrow(card) }}</span>
              <span class="card__title">{{ card.title }}</span>
              <span v-if="card.tagline || card.logline" class="card__hook">{{
                card.tagline ?? card.logline
              }}</span>
            </RouterLink>
          </li>
        </ul>
      </template>
    </main>

    <footer class="public__foot mono">{{ t('publicShare.footer') }}</footer>
  </div>
</template>

<style scoped>
.public {
  display: grid;
  grid-template-rows: auto 1fr auto;
  min-height: 100vh;
  background: var(--bg);
}
.public__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-4);
  padding: var(--sp-4) var(--sp-6);
  border-bottom: var(--hairline) solid var(--border);
}
.public__company {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
}
.public__logo {
  flex: none;
  border-radius: var(--r-sm);
  object-fit: cover;
}
.public__company-name {
  overflow: hidden;
  color: var(--text);
  font-weight: var(--fw-bold);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.public__main {
  display: grid;
  align-content: start;
  gap: var(--sp-6);
  width: 100%;
  max-width: 72rem;
  margin: 0 auto;
  padding: var(--sp-8) var(--sp-6);
}
.public__intro {
  display: grid;
  gap: var(--sp-2);
}
.public__shared {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.public__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-2xl);
  font-weight: var(--fw-heavy);
  line-height: var(--lh-tight);
}
.public__note {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
  white-space: pre-wrap;
}
.public__title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-4);
}
.public__views {
  display: inline-flex;
  margin-left: auto;
  padding: var(--sp-1);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  background: var(--surface);
}
.public__view {
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-4);
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
  cursor: pointer;
  transition:
    background var(--t-fast) ease,
    color var(--t-fast) ease;
}
.public__view:hover {
  color: var(--text);
}
.public__view[aria-pressed='true'] {
  background: var(--card2);
  color: var(--text);
}
.public__view:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.public__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: var(--sp-5);
  margin: 0;
  padding: 0;
  list-style: none;
}
.card {
  display: grid;
  gap: var(--sp-2);
  height: 100%;
  padding: 0 0 var(--sp-5);
  overflow: hidden;
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
  color: var(--text);
  text-decoration: none;
}
.card:hover {
  border-color: var(--border2);
}
.card:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.card__cover {
  height: 9rem;
  background: linear-gradient(160deg, var(--card2), var(--surface));
}
.card__cover--image {
  background: var(--pm-cover) center / cover no-repeat;
}
.card__eyebrow,
.card__title,
.card__hook {
  padding: 0 var(--sp-5);
}
.card__eyebrow {
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.card__title {
  font-size: var(--fs-lg);
  font-weight: var(--fw-heavy);
}
.card__hook {
  color: var(--text2);
  font-size: var(--fs-sm);
  font-style: italic;
  line-height: var(--lh-body);
}
.public__foot {
  padding: var(--sp-5) var(--sp-6);
  color: var(--text3);
  font-size: var(--fs-2xs);
  text-align: center;
}
@media (max-width: 760px) {
  .public__main {
    padding: var(--sp-6) var(--sp-4);
  }
}
</style>
