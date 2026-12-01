<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1TasksIndex, type TaskResource, type V1TasksIndexParams } from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import { PmBadge, PmCard } from '@/shared/design-system'
import { useNotificationsStore } from '@/shared/notifications/notificationsStore'
import { dueLabel } from './tasks'

/*
 * Home's "Due this week" (CH-010 T3d): my open tasks due within seven days, overdue first, at most
 * eight; "See all" opens Tasks. K6: loaded with the page and refreshed on the notifications poll
 * (no timer of its own); one indexed query (TaskQueryPlanTest).
 */
const { t } = useI18n()
const company = useCompanyStore()
const notifications = useNotificationsStore()
const tasks = ref<TaskResource[]>([])
const loaded = ref(false)

async function load(): Promise<void> {
  try {
    const response = await v1TasksIndex({
      'filter[assignee]': 'me',
      'filter[open]': 'true',
      'filter[dueWithin]': 7,
      limit: 8,
    } as unknown as V1TasksIndexParams)
    if (response.status === 200) tasks.value = response.data.data
  } catch {
    // Kept as it was until the next poll.
  } finally {
    loaded.value = true
  }
}
let stop: (() => void) | null = null
onMounted(() => (stop = notifications.onPoll(() => void load())))
onUnmounted(() => stop?.())
watch(
  () => company.activeId,
  () => void load(),
)
</script>

<template>
  <PmCard data-test="home-due">
    <header class="due__head">
      <h2 class="due__title">{{ t('home.dueThisWeek.title') }}</h2>
      <RouterLink to="/tasks" class="due__all" data-test="home-due-all">{{
        t('home.dueThisWeek.seeAll')
      }}</RouterLink>
    </header>
    <p v-if="loaded && tasks.length === 0" class="due__empty" data-test="home-due-empty">
      {{ t('home.dueThisWeek.empty') }}
    </p>
    <ul v-else class="due__list">
      <li v-for="task in tasks" :key="task.id" class="due__row" data-test="home-due-row">
        <RouterLink :to="{ path: '/tasks', query: { task: task.id } }" class="due__link">{{
          task.title
        }}</RouterLink>
        <span v-if="task.project" class="due__project">{{ task.project.title }}</span>
        <PmBadge :tone="task.overdue ? 'danger' : 'neutral'" class="due__when">{{
          dueLabel(task, t)
        }}</PmBadge>
      </li>
    </ul>
  </PmCard>
</template>

<style scoped>
.due__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--sp-3);
  margin-bottom: var(--sp-3);
}
.due__title {
  margin: 0;
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.due__all {
  color: var(--red-text);
  font-size: var(--fs-sm);
  text-decoration: none;
}
.due__all:hover {
  text-decoration: underline;
}
.due__empty {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.due__list {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}
.due__row {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  min-height: var(--control-h);
  border-top: var(--hairline) solid var(--border);
}
.due__row:first-child {
  border-top: 0;
}
.due__link {
  overflow: hidden;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
  text-decoration: none;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.due__link:hover {
  text-decoration: underline;
}
.due__project {
  overflow: hidden;
  color: var(--text2);
  font-size: var(--fs-xs);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.due__when {
  flex: none;
  margin-left: auto;
}
</style>
