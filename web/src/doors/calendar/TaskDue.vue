<script setup lang="ts">
import { Check } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { TaskResource } from '@/api/generated/prodmee'

/* A task's due date on the calendar (CH-010 T5c, the tasks layer): a dashed chip that opens it. */
defineProps<{ task: TaskResource }>()
const { t } = useI18n()
</script>

<template>
  <RouterLink
    :to="{ path: '/tasks', query: { task: task.id } }"
    class="due"
    :class="{ 'due--over': task.overdue }"
    :title="t('calendar.taskDue', { title: task.title })"
    data-test="calendar-task"
    @click.stop
    ><Check class="due__mark" :size="12" aria-hidden="true" /><span class="visually-hidden">{{
      t('calendar.taskDue', { title: task.title })
    }}</span
    ><span class="due__title" aria-hidden="true">{{ task.title }}</span></RouterLink
  >
</template>

<style scoped>
.due {
  display: flex;
  gap: var(--sp-1);
  min-width: 0;
  padding: var(--sp-1) var(--sp-2);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-sm);
  color: var(--text2);
  font-size: var(--fs-xs);
  text-decoration: none;
}
.due--over {
  border-color: var(--danger);
  color: var(--danger-text);
}
.due__mark {
  flex: none;
  align-self: center;
}
.due__title {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.due:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
