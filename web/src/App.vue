<script setup lang="ts">
import { watch } from 'vue'
import { RouterView } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { isAppLocale, syncLocale } from '@/i18n/locale'
import { useAuthStore } from '@/shared/auth/authStore'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import PmToaster from '@/shared/design-system/PmToaster.vue'

const { locale } = useI18n()
const auth = useAuthStore()

// <html lang> and the API's Accept-Language follow the UI language.
syncLocale(locale)

// The interface follows the language saved on the account, on every page (P1-02: before, only
// the home page applied it, so opening /members directly showed English to a Spanish account).
watch(
  () => auth.user?.locale,
  (saved) => {
    if (saved && isAppLocale(saved)) locale.value = saved
  },
  { immediate: true },
)
</script>

<template>
  <RouterView />
  <PmToaster />
  <PmConfirm />
</template>
