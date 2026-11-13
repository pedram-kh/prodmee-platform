import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { v1MeProfileShow, type ProfileResource } from '@/api/generated/prodmee'

/**
 * Your own profile (P1-04, D8): loaded with the shell, so the sidebar user row shows your photo;
 * replaced after every save or photo change.
 */
export const useProfileStore = defineStore('profile', () => {
  const mine = ref<ProfileResource | null>(null)
  const photo = computed(() => mine.value?.photo ?? null)

  async function load(): Promise<void> {
    const response = await v1MeProfileShow()
    if (response.status === 200) mine.value = response.data.data
  }

  function set(profile: ProfileResource): void {
    mine.value = profile
  }

  function reset(): void {
    mine.value = null
  }

  return { mine, photo, load, set, reset }
})
