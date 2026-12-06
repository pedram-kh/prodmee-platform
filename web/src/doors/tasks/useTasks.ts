import { ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1TasksIndex,
  v1TasksStatus,
  type TaskResource,
  type V1TasksIndexParams,
  type TaskStatusRequest,
} from '@/api/generated/prodmee'
import { useToast } from '@/shared/design-system'
import { useTaskCountsStore } from './taskCountsStore'

/**
 * Tasks for a page (CH-010): load with the filters, move optimistically (a 409 puts the card where
 * the server has it, with a toast, as the project board), a new task put in (CH-011 X2: the dialog
 * creates it), and the badge refreshed after each change the person makes.
 */
export function useTasks(params: () => V1TasksIndexParams) {
  const { t } = useI18n()
  const toast = useToast()
  const counts = useTaskCountsStore()
  const tasks: Ref<TaskResource[]> = ref([])
  const state = ref<'loading' | 'ready' | 'error'>('loading')

  async function load(): Promise<void> {
    state.value = 'loading'
    const response = await v1TasksIndex(params())
    if (response.status === 200) {
      tasks.value = response.data.data
      state.value = 'ready'
    } else state.value = 'error'
  }

  function replace(task: TaskResource): void {
    tasks.value = tasks.value.map((x) => (x.id === task.id ? task : x))
  }

  async function move(task: TaskResource, to: string): Promise<void> {
    const from = task.status
    replace({ ...task, status: to })
    const response = await v1TasksStatus(task.id, { from, to } as TaskStatusRequest)
    if (response.status === 200) {
      replace(response.data.data)
      toast.show(
        t('tasks.toast.moved', { title: task.title, status: t(`tasks.status.${to}`) }),
        'ok',
      )
    } else if (response.status === 409) {
      toast.show(t('errors.task_status_conflict'), 'error')
      await load()
    } else {
      replace(task)
      toast.show(t('errors.generic'), 'error')
    }
    void counts.refresh()
  }

  function insert(task: TaskResource): void {
    tasks.value = [task, ...tasks.value.filter((x) => x.id !== task.id)]
    void counts.refresh()
  }

  function removeLocal(id: string): void {
    tasks.value = tasks.value.filter((x) => x.id !== id)
    void counts.refresh()
  }

  return { tasks, state, load, move, insert, replace, removeLocal }
}
