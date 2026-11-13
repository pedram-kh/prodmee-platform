<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { Bell } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeNotificationsIndex,
  v1MeNotificationsRead,
  v1MeNotificationsReadAll,
  type NotificationResource,
} from '@/api/generated/prodmee'
import { PmButton, PmCard, PmEmptyState, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import NotificationList from './NotificationList.vue'
import { useNotificationsStore } from './notificationsStore'

/* All your notifications (P1-05, D5): newest first, "Load more", mark read, mark all read. */
const { t } = useI18n()
const store = useNotificationsStore()
const items = ref<NotificationResource[]>([])
const cursor = ref<string | null>(null)
const loaded = ref(false)

async function load(more = false): Promise<void> {
  const response = await v1MeNotificationsIndex({
    limit: 20,
    ...(more && cursor.value ? { cursor: cursor.value } : {}),
  })
  if (response.status !== 200) return
  items.value = more ? [...items.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor ?? null
  loaded.value = true
}

onMounted(() => void load())

async function read(id: string): Promise<void> {
  if ((await v1MeNotificationsRead(id)).status === 204) {
    items.value = items.value.map((n) => (n.id === id ? { ...n, read: true } : n))
    void store.refresh()
  }
}

async function readAll(): Promise<void> {
  if ((await v1MeNotificationsReadAll()).status === 204) {
    items.value = items.value.map((n) => ({ ...n, read: true }))
    store.set(0)
  }
}
</script>

<template>
  <div class="page">
    <PmPageHeader :title="t('notifications.title')">
      <template v-if="items.some((n) => !n.read)" #actions>
        <PmButton data-test="notifications-page-read-all" @click="readAll">{{
          t('notifications.markAllRead')
        }}</PmButton>
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="!loaded" />
    <PmCard v-else-if="items.length === 0">
      <PmEmptyState :title="t('notifications.empty')" :icon="Bell" />
    </PmCard>
    <PmCard v-else :padded="false" data-test="notifications-page">
      <NotificationList :items="items" @read="read" />
    </PmCard>
    <PmButton v-if="cursor" data-test="notifications-more" @click="load(true)">{{
      t('activity.loadMore')
    }}</PmButton>
  </div>
</template>

<style scoped>
.page {
  display: grid;
  gap: var(--sp-5);
}
</style>
