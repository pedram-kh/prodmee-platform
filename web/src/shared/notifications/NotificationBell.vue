<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Bell } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeNotificationsIndex,
  v1MeNotificationsRead,
  v1MeNotificationsReadAll,
  type NotificationResource,
} from '@/api/generated/prodmee'
import { PmButton, PmIcon, PmPopover, PmSpinner } from '@/shared/design-system'
import NotificationList from './NotificationList.vue'
import { useNotificationsStore } from './notificationsStore'

/*
 * The bell in the header bar (P1-05, D10, P9 = A): the unread count as the prototype's count pill
 * (nav-tag, line 1529; "9+" above 9), opening the latest 8 notifications.
 */
const { t } = useI18n()
const store = useNotificationsStore()
const open = ref(false)
const loading = ref(false)
const items = ref<NotificationResource[]>([])
const badge = computed(() => (store.unread > 9 ? '9+' : String(store.unread)))

async function load(): Promise<void> {
  loading.value = true
  try {
    const response = await v1MeNotificationsIndex({ limit: 8 })
    if (response.status === 200) items.value = response.data.data
  } finally {
    loading.value = false
  }
}

watch(open, (isOpen) => {
  if (isOpen) void load()
})

async function read(id: string): Promise<void> {
  const response = await v1MeNotificationsRead(id)
  if (response.status === 204) {
    items.value = items.value.map((n) => (n.id === id ? { ...n, read: true } : n))
    store.set(Math.max(0, store.unread - 1))
  }
}

async function readAll(): Promise<void> {
  const response = await v1MeNotificationsReadAll()
  if (response.status === 204) {
    items.value = items.value.map((n) => ({ ...n, read: true }))
    store.set(0)
  }
}
</script>

<template>
  <PmPopover v-model:open="open" :label="t('notifications.title')" align="end">
    <template #trigger>
      <!-- The accessible name keeps the visible count (WCAG 2.5.3, label in name). -->
      <button type="button" class="bell" data-test="notification-bell">
        <span class="visually-hidden">{{
          store.unread > 0 ? `${t('notifications.unreadLabel')} ` : t('notifications.title')
        }}</span>
        <PmIcon :icon="Bell" />
        <span v-if="store.unread > 0" class="bell__count" data-test="notification-count">{{
          badge
        }}</span>
      </button>
    </template>
    <div class="panel" data-test="notification-panel">
      <header class="panel__head">
        <h2 class="panel__title">{{ t('notifications.title') }}</h2>
        <PmButton
          v-if="items.some((n) => !n.read)"
          variant="ghost"
          size="sm"
          data-test="notifications-read-all"
          @click="readAll"
          >{{ t('notifications.markAllRead') }}</PmButton
        >
      </header>
      <PmSpinner v-if="loading && items.length === 0" />
      <p v-else-if="items.length === 0" class="panel__empty">{{ t('notifications.empty') }}</p>
      <NotificationList v-else :items="items" @read="read" @navigated="open = false" />
      <footer class="panel__foot">
        <PmButton
          variant="ghost"
          size="sm"
          to="/notifications"
          data-test="notifications-view-all"
          @click="open = false"
          >{{ t('notifications.viewAll') }}</PmButton
        >
      </footer>
    </div>
  </PmPopover>
</template>

<style scoped>
.bell {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: var(--control-h);
  height: var(--control-h);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: transparent;
  color: var(--text);
  cursor: pointer;
}
.bell:hover {
  background: var(--card2);
}
.bell__count {
  position: absolute;
  top: calc(-1 * var(--sp-2));
  right: calc(-1 * var(--sp-2));
  min-width: var(--sp-6);
  padding: 0 var(--sp-1);
  border-radius: var(--r-pill);
  background: var(--red);
  color: var(--on-red);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  line-height: var(--lh-tight);
  text-align: center;
}
.panel__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
  padding: var(--sp-5) var(--sp-9) var(--sp-3) var(--sp-5);
}
.panel__title {
  margin: 0;
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.panel__empty {
  margin: 0;
  padding: var(--sp-5);
  color: var(--text2);
}
.panel__foot {
  display: flex;
  justify-content: flex-end;
  padding: var(--sp-2) var(--sp-3);
}
</style>
