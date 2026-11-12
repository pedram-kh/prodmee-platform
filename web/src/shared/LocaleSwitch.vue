<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { SUPPORTED_LOCALES, type AppLocale } from '@/i18n'

// Language buttons for pages outside the shell (inside it, the user menu switches language).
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
      class="locale-switch__option"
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
  display: inline-flex;
  gap: var(--sp-1);
  padding: var(--sp-1);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card);
}
.locale-switch__option {
  padding: var(--sp-1) var(--sp-4);
  border: 0;
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font-size: var(--fs-sm);
  cursor: pointer;
}
.locale-switch__option[aria-pressed='true'] {
  background: var(--card2);
  color: var(--text);
  font-weight: var(--fw-semibold);
}
</style>
