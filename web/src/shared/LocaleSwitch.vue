<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { SUPPORTED_LOCALES, type AppLocale } from '@/i18n'

const emit = defineEmits<{ change: [locale: AppLocale] }>()
const { t, locale } = useI18n()

function choose(next: AppLocale): void {
  locale.value = next
  emit('change', next)
}
</script>

<template>
  <div class="locale-switch" role="group" :aria-label="t('locale.label')">
    <button
      v-for="code in SUPPORTED_LOCALES"
      :key="code"
      type="button"
      :lang="code"
      :aria-pressed="locale === code"
      :data-test="`locale-${code}`"
      @click="choose(code)"
    >
      {{ t(`locale.${code}`) }}
    </button>
  </div>
</template>

<style scoped>
.locale-switch {
  display: flex;
  gap: 0.5rem;
}
.locale-switch button {
  padding: 0.4rem 0.8rem;
  border: 1px solid #888;
  border-radius: 6px;
  background: #fff;
  cursor: pointer;
  font: inherit;
}
.locale-switch button[aria-pressed='true'] {
  background: #1a1a1a;
  color: #fff;
}
.locale-switch button:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
