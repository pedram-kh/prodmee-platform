<script setup lang="ts">
import { bothNames } from './format'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1AdminActivity, type V1AdminActivity200DataItem } from '@/api/generated/prodmee'
import { PmButton, PmCard, PmEmptyState } from '@/shared/design-system'
import { fullDate, relativeTime } from '@/shared/time'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/* The platform's activity log (P1-07, D4): who did what on the platform, newest first. */
const admin = useAdminStore()
const { t, locale } = useI18n()
const entries = ref<V1AdminActivity200DataItem[]>([])
const cursor = ref<string | null>(null)

async function load(more = false): Promise<void> {
  const response = await admin.read(() =>
    v1AdminActivity({
      limit: 50,
      ...(more && cursor.value ? { cursor: cursor.value } : {}),
    }),
  )
  if (response.status !== 200) return
  entries.value = more ? [...entries.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

function listKind(kind: unknown): string {
  return typeof kind === 'string' ? t(`activity.kinds.${kind}`) : ''
}
function listFields(fields: unknown): string {
  return Array.isArray(fields)
    ? fields.map((f) => t(`activity.fields.${String(f)}`)).join(', ')
    : ''
}
</script>

<template>
  <AdminGate :title="t('admin.activity.title')">
    <PmEmptyState v-if="entries.length === 0" :title="t('admin.activity.empty')" />
    <PmCard v-else>
      <ul class="admin-log" data-test="admin-activity">
        <li v-for="e in entries" :key="e.id">
          <span>{{
            t(`admin.events.${e.event}`, {
              actor: e.actorName
                ? bothNames(e.actorName, e.actorDisplayName, t)
                : t('admin.activity.operator'),
              subject: e.subjectLabel ?? t('activity.someone'),
              flag: String(e.properties['flag'] ?? ''),
              // P4 run 3 (V4): a content list's kind, and which names a rename changed.
              kind: listKind(e.properties['kind']),
              fields: listFields(e.properties['fields']),
            })
          }}</span>
          <time :datetime="e.createdAt" :title="fullDate(e.createdAt, locale)">{{
            relativeTime(e.createdAt, locale)
          }}</time>
        </li>
      </ul>
    </PmCard>
    <PmButton v-if="cursor" @click="load(true)">{{ t('activity.loadMore') }}</PmButton>
  </AdminGate>
</template>

<style scoped>
.admin-log {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.admin-log li {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--sp-3);
}
.admin-log time {
  color: var(--text3);
  font-size: var(--fs-sm);
}
</style>
