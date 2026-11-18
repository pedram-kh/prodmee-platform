<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { Copy, ExternalLink, Pencil, Plus, RefreshCw, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ShowcasesDestroy,
  v1ShowcasesIndex,
  v1ShowcasesRegenerate,
  type ProjectResource,
  type ShowcaseResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmEmptyState,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { fullDate, shortDate } from '@/shared/time'
import ShowcaseDialog from './ShowcaseDialog.vue'

/*
 * Showcases in Sales (P2-04; prototype 3982-4068): several projects behind one link. Each card:
 * its projects, whether documents are shared, the expiry, the views; copy, preview, edit, a new
 * link (the old stops at once) and delete. A member sees only showcases whose projects they all
 * see (DA-T14, the server's list).
 * Walk F4, F5: "New showcase" is the Sales page's header button (as New pitch and New buyer), which
 * calls `edit(null)`; an empty list repeats it under its text. The page's count comes from `count`.
 */
const props = defineProps<{ projects: ProjectResource[] }>()
const emit = defineEmits<{ count: [count: number] }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()

const showcases = ref<ShowcaseResource[]>([])
const loading = ref(true)
const editing = ref<ShowcaseResource | null>(null)
const dialog = ref(false)

async function load(): Promise<void> {
  loading.value = true
  const response = await v1ShowcasesIndex()
  if (response.status === 200) showcases.value = response.data.data
  else toast.show(t('showcases.loadFailed'), 'error')
  emit('count', showcases.value.length)
  loading.value = false
}
onMounted(load)
watch(() => company.activeId, load)

function edit(showcase: ShowcaseResource | null): void {
  editing.value = showcase
  dialog.value = true
}

async function copy(showcase: ShowcaseResource): Promise<void> {
  try {
    await navigator.clipboard.writeText(showcase.url)
    toast.show(t('share.copied'), 'ok')
  } catch {
    toast.show(t('share.copyFailed'), 'error')
  }
}

async function regenerate(showcase: ShowcaseResource): Promise<void> {
  const ok = await confirm({
    title: t('share.regenerateTitle'),
    message: t('share.regenerateConfirm'),
    confirmLabel: t('share.regenerate'),
  })
  if (!ok) return
  const response = await v1ShowcasesRegenerate(showcase.id)
  if (response.status === 200) {
    Object.assign(showcase, response.data.data)
    toast.show(t('share.regenerated'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

async function remove(showcase: ShowcaseResource): Promise<void> {
  const ok = await confirm({
    title: t('showcases.deleteTitle'),
    message: t('showcases.deleteConfirm', { title: showcase.title }),
    confirmLabel: t('showcases.delete'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ShowcasesDestroy(showcase.id)
  if (response.status === 204) {
    showcases.value = showcases.value.filter((s) => s.id !== showcase.id)
    emit('count', showcases.value.length)
    toast.show(t('showcases.deleted'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

function views(s: ShowcaseResource): string {
  return s.viewCount > 0 && s.lastViewedAt
    ? t(
        'share.views',
        { count: s.viewCount, when: fullDate(s.lastViewedAt, locale.value) },
        s.viewCount,
      )
    : t('share.noViews')
}
defineExpose({ edit })
</script>

<template>
  <div class="showcases">
    <p class="showcases__intro">{{ t('showcases.intro') }}</p>
    <PmSkeleton v-if="loading" :lines="3" />
    <PmEmptyState
      v-else-if="showcases.length === 0"
      :title="t('showcases.emptyTitle')"
      :text="t('showcases.emptyText')"
      data-test="showcases-empty"
    >
      <PmButton
        variant="primary"
        :icon="Plus"
        :disabled="props.projects.length === 0"
        data-test="new-showcase-empty"
        @click="edit(null)"
        >{{ t('showcases.new') }}</PmButton
      >
    </PmEmptyState>
    <ul v-else class="showcases__list" data-test="showcases-list">
      <li v-for="s in showcases" :key="s.id" class="showcase" :data-showcase="s.id">
        <div class="showcase__text">
          <h3 class="showcase__title">{{ s.title }}</h3>
          <p v-if="s.note" class="showcase__note">{{ s.note }}</p>
          <p class="showcase__projects">{{ s.projects.map((p) => p.title).join(' · ') }}</p>
          <p class="showcase__meta mono">
            <PmBadge v-if="s.shareDocuments" tone="ok">{{ t('showcases.documentsOn') }}</PmBadge>
            <span v-if="s.expiresAt">{{
              t('showcases.expires', { date: shortDate(s.expiresAt, locale) })
            }}</span>
            <span data-test="showcase-views">{{ views(s) }}</span>
          </p>
        </div>
        <div class="showcase__actions">
          <PmButton :icon="Copy" size="sm" data-test="showcase-copy" @click="copy(s)">{{
            t('share.copy')
          }}</PmButton>
          <a
            class="showcase__preview"
            :href="s.url"
            target="_blank"
            rel="noopener noreferrer"
            data-test="showcase-preview"
            ><ExternalLink :size="16" aria-hidden="true" />{{ t('share.preview') }}</a
          >
          <PmButton
            :icon="Pencil"
            size="sm"
            :label="t('showcases.editNamed', { title: s.title })"
            data-test="showcase-edit"
            @click="edit(s)"
            >{{ t('showcases.edit') }}</PmButton
          >
          <PmButton
            :icon="RefreshCw"
            size="sm"
            data-test="showcase-regenerate"
            @click="regenerate(s)"
            >{{ t('share.regenerate') }}</PmButton
          >
          <PmButton
            :icon="Trash2"
            size="sm"
            variant="danger"
            :label="t('showcases.deleteNamed', { title: s.title })"
            data-test="showcase-delete"
            @click="remove(s)"
            >{{ t('showcases.delete') }}</PmButton
          >
        </div>
      </li>
    </ul>
    <ShowcaseDialog v-model:open="dialog" :showcase="editing" :projects="projects" @saved="load" />
  </div>
</template>

<style scoped>
.showcases {
  display: grid;
  gap: var(--sp-5);
}
.showcases__intro {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.showcases__list {
  display: grid;
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.showcase {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.showcase__text {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
}
.showcase__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.showcase__note,
.showcase__projects {
  margin: 0;
  overflow-wrap: anywhere;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.showcase__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.showcase__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
}
.showcase__preview {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  padding: 0 var(--sp-2);
  color: var(--red-text);
  font-size: var(--fs-sm);
}
</style>
