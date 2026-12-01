import { defineStore } from 'pinia'
import { ref } from 'vue'

import { v1TasksCounts } from '@/api/generated/prodmee'

/**
 * CH-010 K6: the signed-in person's open tasks (the menu's badge) and how many are overdue. Loaded
 * with the page and refreshed on the notifications poll (no polling of its own), and after the
 * person changes a task here.
 */
export const useTaskCountsStore = defineStore('taskCounts', () => {
  const open = ref(0)
  const overdue = ref(0)

  async function refresh(): Promise<void> {
    try {
      const response = await v1TasksCounts()
      if (response.status === 200) {
        open.value = response.data.data.open
        overdue.value = response.data.data.overdue
      }
    } catch {
      // The badge waits for the next poll.
    }
  }

  function reset(): void {
    open.value = 0
    overdue.value = 0
  }

  return { open, overdue, refresh, reset }
})
