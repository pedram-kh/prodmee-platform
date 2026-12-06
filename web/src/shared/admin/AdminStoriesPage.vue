<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1AdminStoriesIndex,
  v1AdminStoriesRepublish,
  v1AdminStoriesUnpublish,
  type AdminStoryResource,
  type V1AdminStoriesIndexParams,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSelect,
  PmTable,
  PmTextarea,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { storyStatusKey } from '@/doors/content/content'
import { fullDate } from '@/shared/time'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * P4 (P10 = A): the console's stories, for moderation. Find a story by its title or the writer's
 * pen name, filter by status; Unpublish a published story with a reason the writer is told (3 to
 * 500 characters), and Republish one Prodmee unpublished. Both need a fresh second-factor code, as
 * disabling an account does. Never a material or a thread.
 */
const admin = useAdminStore()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const stories = ref<AdminStoryResource[]>([])
const cursor = ref<string | null>(null)
const search = ref('')
const status = ref('')
const refusal = ref<string | null>(null)
const target = ref<AdminStoryResource | null>(null)
const dialogOpen = ref(false)
const reason = ref('')
const busy = ref(false)

const PUBLISHED = ['available', 'negotiating', 'optioned']
const statuses = computed(() => [
  { value: '', label: t('admin.stories.anyStatus') },
  ...['draft', 'available', 'negotiating', 'optioned', 'withdrawn'].map((s) => ({
    value: s,
    label: t(`content.status.${s}`),
  })),
])

async function load(more = false): Promise<void> {
  const params: Record<string, string> = {}
  if (search.value.trim()) params['q'] = search.value.trim()
  if (status.value) params['status'] = status.value
  if (more && cursor.value) params['cursor'] = cursor.value
  const response = await admin.read(() => v1AdminStoriesIndex(params as V1AdminStoriesIndexParams))
  if (response.status !== 200) return
  stories.value = more ? [...stories.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.next_cursor
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())
watch(status, () => void load())

function askUnpublish(story: AdminStoryResource): void {
  target.value = story
  reason.value = ''
  refusal.value = null
  dialogOpen.value = true
}

const reasonOk = computed(() => {
  const n = reason.value.trim().length
  return n >= 3 && n <= 500
})

async function unpublish(): Promise<void> {
  const story = target.value
  if (!story || !reasonOk.value) return
  busy.value = true
  const text = reason.value.trim()
  const response = await admin.act(() => v1AdminStoriesUnpublish(story.id, { reason: text }))
  busy.value = false
  if (response.status === 200) {
    dialogOpen.value = false
    toast.show(t('admin.stories.unpublished', { title: story.title }), 'ok')
    await load()
    return
  }
  refusal.value = errorCode(response.data) ?? 'generic'
}

async function republish(story: AdminStoryResource): Promise<void> {
  const ok = await confirm({
    title: t('admin.stories.republishTitle'),
    message: t('admin.stories.republishText', { title: story.title }),
    confirmLabel: t('admin.stories.republish'),
  })
  if (!ok) return
  refusal.value = null
  const response = await admin.act(() => v1AdminStoriesRepublish(story.id))
  if (response.status === 200) {
    toast.show(t('admin.stories.republished', { title: story.title }), 'ok')
    await load()
    return
  }
  refusal.value = errorCode(response.data) ?? 'generic'
}

function refusalText(code: string): string {
  return code === 'story_not_withdrawn' || code === 'story_not_published'
    ? t(`content.errors.${code}`)
    : t('errors.generic')
}
</script>

<template>
  <AdminGate :title="t('admin.stories.title')">
    <PmCard>
      <form class="admin-search" role="search" @submit.prevent="load()">
        <PmField :label="t('admin.stories.search')">
          <PmInput v-model="search" type="search" data-test="admin-stories-search" />
        </PmField>
        <PmField :label="t('admin.status')">
          <PmSelect v-model="status" :options="statuses" data-test="admin-stories-status" />
        </PmField>
        <PmButton type="submit">{{ t('admin.searchButton') }}</PmButton>
      </form>
    </PmCard>
    <PmNotice v-if="refusal && !dialogOpen" tone="error" data-test="admin-stories-refusal">{{
      refusalText(refusal)
    }}</PmNotice>
    <PmTable
      :columns="[
        { key: 'title', label: t('admin.stories.storyTitle') },
        { key: 'penName', label: t('admin.stories.writer') },
        { key: 'status', label: t('admin.status') },
        { key: 'published', label: t('admin.stories.published') },
        { key: 'actions', label: t('admin.stories.actions') },
      ]"
      :rows="
        stories.map((s) => ({
          id: s.id,
          title: s.title,
          logline: s.logline,
          penName: s.penName,
          status: s.status,
          byProdmee: s.withdrawnByProdmee,
          reason: s.withdrawReason,
          published: s.publishedAt ? fullDate(s.publishedAt, locale) : '—',
          story: s,
        }))
      "
      :row-key="(r) => String(r.id)"
      :row-test="(r) => `admin-story-${r.id}`"
      :caption="t('admin.stories.title')"
      :empty="t('admin.stories.empty')"
      data-test="admin-stories"
    >
      <template #cell-title="{ row }">
        <span class="admin-story__title">{{ row.title }}</span>
        <span v-if="row.logline" class="admin-story__sub">{{ row.logline }}</span>
      </template>
      <template #cell-status="{ row }">
        <PmBadge
          :status="
            storyStatusKey({ status: String(row.status), withdrawnByProdmee: !!row.byProdmee })
          "
        />
        <span v-if="row.reason" class="admin-story__sub" data-test="admin-story-reason">{{
          t('admin.stories.reason', { reason: row.reason })
        }}</span>
      </template>
      <template #cell-actions="{ row }">
        <PmButton
          v-if="PUBLISHED.includes(String(row.status))"
          size="sm"
          variant="danger"
          data-test="admin-story-unpublish"
          @click="askUnpublish(row.story as AdminStoryResource)"
          >{{ t('admin.stories.unpublish') }}</PmButton
        >
        <PmButton
          v-else-if="row.status === 'withdrawn' && row.byProdmee"
          size="sm"
          data-test="admin-story-republish"
          @click="republish(row.story as AdminStoryResource)"
          >{{ t('admin.stories.republish') }}</PmButton
        >
      </template>
    </PmTable>
    <PmButton v-if="cursor" @click="load(true)">{{ t('activity.loadMore') }}</PmButton>
    <PmDialog
      v-model:open="dialogOpen"
      :title="t('admin.stories.unpublishTitle', { title: target?.title ?? '' })"
      :description="t('admin.stories.unpublishText')"
      initial-focus="textarea"
    >
      <form id="admin-unpublish" class="admin-unpublish" novalidate @submit.prevent="unpublish">
        <PmField
          :label="t('admin.stories.reasonLabel')"
          :hint="t('admin.stories.reasonHint')"
          required
        >
          <PmTextarea
            v-model="reason"
            :rows="3"
            maxlength="500"
            data-test="admin-unpublish-reason"
          />
        </PmField>
        <PmNotice v-if="refusal" tone="error" role="alert">{{ refusalText(refusal) }}</PmNotice>
      </form>
      <template #footer>
        <PmButton variant="ghost" @click="dialogOpen = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          form="admin-unpublish"
          variant="danger"
          :loading="busy"
          :disabled="!reasonOk"
          data-test="admin-unpublish-confirm"
          >{{ t('admin.stories.unpublish') }}</PmButton
        >
      </template>
    </PmDialog>
  </AdminGate>
</template>

<style scoped>
.admin-search {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--sp-3);
}
.admin-story__title {
  display: block;
  font-weight: var(--fw-semibold);
}
.admin-story__sub {
  display: block;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.admin-unpublish {
  display: grid;
  gap: var(--sp-4);
}
</style>
