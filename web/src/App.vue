<script setup lang="ts">
import { RouterView } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { syncLocale } from '@/i18n/locale'

// <html lang> and the API's Accept-Language follow the UI language.
syncLocale(useI18n().locale)
</script>

<template>
  <RouterView />
</template>
