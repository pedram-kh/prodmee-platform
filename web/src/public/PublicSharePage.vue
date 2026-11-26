<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { ChevronLeft, Download, ExternalLink, Link2Off } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { PublicDocumentResource, PublicProjectResource } from '@/api/generated/prodmee'
import { publicDocumentUrl, publicShare, publicShowcaseProject } from '@/api/publicFetch'
import OnePager, { type OnePagerFields } from '@/doors/slate/OnePager.vue'
import LocaleSwitch from '@/shared/LocaleSwitch.vue'
import { PmButton, PmEmptyState, PmNotice, PmSkeleton, useToast } from '@/shared/design-system'

/*
 * The client's page for a shared project, or for one project of a showcase (`/s/:token/:projectId`,
 * with a way back to the showcase) (P2-04, QA1 = A; prototype 2258-2265, 4057): the company's
 * name and logo, the creative one-pager, and the documents when the company shares them. Outside
 * the app shell; never loads the company store; its requests carry no person's token and no
 * X-Company (C3, publicFetch). Every unavailable case is the same "no longer available" (D-A4).
 */
const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()

const page = ref<PublicProjectResource | null>(null)
const state = ref<'loading' | 'ready' | 'unavailable' | 'busy' | 'error'>('loading')
const token = computed(() => String(route.params.token ?? ''))
const projectId = computed(() => String(route.params.projectId ?? ''))
const kind = computed<'share' | 'showcase'>(() => (projectId.value ? 'showcase' : 'share'))

/*
 * CH-003 F2: Back keeps the place. The showcase address this page was opened from (its view and its
 * centred project, both in the query) when there is one; otherwise the showcase centred on this
 * project.
 */
const router = useRouter()
const backTo = computed<RouteLocationRaw>(() => {
  const showcase = `/s/${token.value}`
  const back: unknown = router.options.history.state.back
  if (typeof back === 'string' && (back === showcase || back.startsWith(`${showcase}?`)))
    return back
  return {
    name: 'public-showcase',
    params: { token: token.value },
    query: { project: projectId.value },
  }
})

async function load(): Promise<void> {
  state.value = 'loading'
  const answer = projectId.value
    ? await publicShowcaseProject(token.value, projectId.value)
    : await publicShare(token.value)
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
watch([token, projectId], load)

const sheet = computed<OnePagerFields | null>(() => {
  const p = page.value
  return p
    ? {
        title: p.title,
        format: p.format,
        genre: p.genre,
        tagline: p.tagline,
        logline: p.logline,
        concept: p.concept,
        whyNow: p.whyNow,
        references: p.references,
        participants: p.participants,
        language: p.language,
        episodes: p.episodes,
        territory: p.territory,
        packaging: p.packaging,
        coverHero: p.cover?.hero ?? null,
      }
    : null
})

function size(bytes: number | null): string {
  if (bytes === null) return ''
  const mb = bytes / (1024 * 1024)
  return mb >= 1
    ? `${mb.toLocaleString(locale.value, { maximumFractionDigits: 1 })} MB`
    : `${Math.max(1, Math.round(bytes / 1024)).toLocaleString(locale.value)} KB`
}
function facts(doc: PublicDocumentResource): string {
  return [
    t(`documents.kinds.${doc.kind}`),
    doc.pages ? t('documents.pages', { count: doc.pages }, doc.pages) : '',
    size(doc.size),
  ]
    .filter(Boolean)
    .join(' · ')
}

async function openDocument(doc: PublicDocumentResource, download: boolean): Promise<void> {
  const answer = await publicDocumentUrl(kind.value, token.value, doc.id, download)
  if (answer.status !== 200 || !answer.data) {
    toast.show(t('publicShare.openFailed'), 'error')
    await load()
    return
  }
  if (download) {
    const a = document.createElement('a')
    a.href = answer.data.url
    a.rel = 'noopener'
    a.click()
  } else {
    window.open(answer.data.url, '_blank', 'noopener')
  }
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
      <template v-else-if="page && sheet">
        <PmButton
          v-if="kind === 'showcase'"
          class="public__back"
          :icon="ChevronLeft"
          :to="backTo"
          data-test="public-back"
          >{{ t('publicShare.backToShowcase') }}</PmButton
        >
        <p class="public__shared mono">
          {{ t('publicShare.sharedBy', { company: page.company.name }) }}
        </p>
        <OnePager :sheet="sheet" data-test="public-one-pager" />
        <section v-if="page.documents.length" class="public__docs" data-test="public-documents">
          <h2 class="public__docs-title">{{ t('publicShare.documents') }}</h2>
          <ul class="public__doc-list">
            <li
              v-for="doc in page.documents"
              :key="doc.id"
              class="public__doc"
              :data-test="`public-document-${doc.id}`"
            >
              <div class="public__doc-text">
                <span class="public__doc-name">{{ doc.name }}</span>
                <span class="public__doc-facts mono">{{ facts(doc) }}</span>
              </div>
              <div class="public__doc-actions">
                <PmButton
                  v-if="doc.kind === 'pdf' || doc.kind === 'image'"
                  :icon="ExternalLink"
                  size="sm"
                  :label="t('documents.open', { name: doc.name })"
                  data-test="public-document-open"
                  @click="openDocument(doc, false)"
                  >{{ t('publicShare.open') }}</PmButton
                >
                <PmButton
                  :icon="Download"
                  size="sm"
                  :label="t('documents.download', { name: doc.name })"
                  data-test="public-document-download"
                  @click="openDocument(doc, true)"
                  >{{ t('publicShare.download') }}</PmButton
                >
              </div>
            </li>
          </ul>
        </section>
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
  max-width: 60rem;
  margin: 0 auto;
  padding: var(--sp-8) var(--sp-6);
}
.public__back {
  justify-self: start;
}
.public__shared {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.public__docs {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.public__docs-title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.public__doc-list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.public__doc {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.public__doc-text {
  display: grid;
  gap: var(--sp-1);
  min-width: 0;
}
.public__doc-name {
  overflow-wrap: anywhere;
  color: var(--text);
}
.public__doc-facts {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.public__doc-actions {
  display: flex;
  gap: var(--sp-2);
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
