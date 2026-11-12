<script setup lang="ts">
import { useI18n } from 'vue-i18n'

// Spinner with an accessible label (role=status).
const props = withDefaults(defineProps<{ label?: string; size?: 'sm' | 'md' }>(), {
  label: undefined,
  size: 'md',
})
const { t } = useI18n()
</script>

<template>
  <span class="pm-spinner" :class="`pm-spinner--${props.size}`" role="status">
    <span class="pm-spinner__ring" aria-hidden="true" />
    <span class="visually-hidden">{{ props.label ?? t('ui.loading') }}</span>
  </span>
</template>

<style scoped>
.pm-spinner {
  display: inline-flex;
  align-items: center;
}
.pm-spinner__ring {
  width: var(--icon-md);
  height: var(--icon-md);
  border: var(--hairline) solid var(--border2);
  border-top-color: currentcolor;
  border-radius: var(--r-round);
  animation: pm-spin 0.8s linear infinite;
}
.pm-spinner--sm .pm-spinner__ring {
  width: var(--icon-sm);
  height: var(--icon-sm);
}
@keyframes pm-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
