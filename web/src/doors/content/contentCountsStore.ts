import { defineStore } from 'pinia'
import { ref } from 'vue'

import { v1ContentCounts, v1MeContentCounts } from '@/api/generated/prodmee'

/**
 * P4 run 2: the Content badges, as the Tasks badge is done (CH-010 K6): loaded with the page,
 * refreshed on the notifications poll (no polling of its own) and after the person answers an
 * offer here. `company` is the active company's offers waiting for its answer (the Slate's
 * "Content" item); `writer` the writer's offers waiting for theirs (the Content door's "Offers").
 */
export const useContentCountsStore = defineStore('contentCounts', () => {
  const company = ref(0)
  const writer = ref(0)

  async function refreshCompany(): Promise<void> {
    try {
      const response = await v1ContentCounts()
      if (response.status === 200) company.value = response.data.data.offers
    } catch {
      // The badge waits for the next poll.
    }
  }

  async function refreshWriter(): Promise<void> {
    try {
      const response = await v1MeContentCounts()
      if (response.status === 200) writer.value = response.data.data.offers
    } catch {
      // The badge waits for the next poll.
    }
  }

  function reset(): void {
    company.value = 0
  }

  return { company, writer, refreshCompany, refreshWriter, reset }
})
