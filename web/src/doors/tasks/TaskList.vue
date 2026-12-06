<script setup lang="ts">
import { type Component } from 'vue'
import { useI18n } from 'vue-i18n'

import type { TaskResource } from '@/api/generated/prodmee'
import { PmBadge, PmTable, type Column } from '@/shared/design-system'
import { dueLabel } from './tasks'

/*
 * The tasks list (CH-010 T2; the casting door's table, L6053@325999): Task, Assignees (CH-011 X3,
 * each marked if they no longer see the project), Project, Due, Priority, Status. The title opens the detail. `hideProject` on a project's own Tasks tab.
 */
const props = defineProps<{ tasks: TaskResource[]; hideProject?: boolean; empty?: string }>()
const emit = defineEmits<{ open: [task: TaskResource] }>()
const { t } = useI18n()
const Table = PmTable as Component

const columns = (): Column[] => [
  { key: 'title', label: t('tasks.list.task') },
  { key: 'assignee', label: t('tasks.list.assignee') },
  ...(props.hideProject ? [] : [{ key: 'project', label: t('tasks.list.project') }]),
  { key: 'due', label: t('tasks.list.due') },
  { key: 'priority', label: t('tasks.list.priority') },
  { key: 'status', label: t('tasks.list.status') },
]
const row = (r: Record<string, unknown>) => r as unknown as TaskResource
</script>

<template>
  <component
    :is="Table"
    :caption="t('tasks.list.caption')"
    :columns="columns()"
    :rows="tasks"
    :row-key="(x: TaskResource) => x.id"
    :row-test="(x: TaskResource) => `task-row-${x.id}`"
    :empty="empty ?? t('tasks.list.empty')"
  >
    <template #cell-title="{ row: r }">
      <button type="button" class="list__title" data-test="task-open" @click="emit('open', row(r))">
        {{ row(r).title }}
      </button>
    </template>
    <template #cell-assignee="{ row: r }">
      <span v-if="!row(r).assignees.length">{{ t('tasks.card.unassigned') }}</span>
      <template v-for="(p, i) in row(r).assignees" :key="p.id"
        ><span>{{ i ? ', ' : '' }}{{ p.name }}</span
        ><span v-if="!p.hasAccess" class="list__warn">
          · {{ t('tasks.card.noAccess') }}</span
        ></template
      >
    </template>
    <template #cell-project="{ row: r }">{{ row(r).project?.title ?? '—' }}</template>
    <template #cell-due="{ row: r }">
      <span :class="{ list__over: row(r).overdue }">{{ dueLabel(row(r), t) || '—' }}</span>
    </template>
    <template #cell-priority="{ row: r }">{{ t(`tasks.priority.${row(r).priority}`) }}</template>
    <template #cell-status="{ row: r }"
      ><PmBadge :status="`task.${row(r).status}` as never"
    /></template>
  </component>
</template>

<style scoped>
.list__title {
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-weight: var(--fw-semibold);
  text-align: left;
  cursor: pointer;
}
.list__title:hover {
  color: var(--red-text);
}
.list__title:focus-visible {
  border-radius: var(--r-sm);
  outline: none;
  box-shadow: var(--focus-ring);
}
.list__over {
  color: var(--danger-text);
}
.list__warn {
  color: var(--warn);
}
</style>
