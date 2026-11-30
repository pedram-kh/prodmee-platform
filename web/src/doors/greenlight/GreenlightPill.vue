<script setup lang="ts">
import { computed } from 'vue'
import { Gavel } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { PmBadge, statusEntry, type StatusKey } from '@/shared/design-system'

/*
 * CH-009 F10 (Pedram 2026-11-30): a greenlight status outside the pipeline page names itself:
 * "Greenlight · In progress", with the gavel, from the one status table (its tone and its word).
 * When the status word is the prefix itself (Spanish: greenlit is "Luz verde"), the word is said
 * once. `compact` (a narrow card) shows the gavel and the word only; the full text stays its
 * accessible name and its title. The project page's button and the card and list pill use it.
 */
const props = defineProps<{ status: string; compact?: boolean; title?: string }>()
const { t } = useI18n()

const key = computed<StatusKey | null>(() => {
  const k = `greenlight.${props.status}` as StatusKey
  return statusEntry(k) ? k : null
})
const word = computed(() => (key.value ? t(statusEntry(key.value)!.label) : ''))
const prefix = computed(() => t('greenlight.pill.prefix'))
const full = computed(() =>
  word.value.toLocaleLowerCase() === prefix.value.toLocaleLowerCase()
    ? word.value
    : t('greenlight.pill.label', { status: word.value }),
)
</script>

<template>
  <PmBadge
    v-if="key"
    :status="key"
    class="gl-pill"
    :title="title ?? full"
    data-test="greenlight-pill"
  >
    <span class="gl-pill__text"
      ><Gavel :size="12" aria-hidden="true" class="gl-pill__icon" /><span
        v-if="compact"
        class="visually-hidden"
        >{{ full }}</span
      ><span v-if="compact" class="gl-pill__word" aria-hidden="true">{{ word }}</span
      ><template v-else>{{ full }}</template></span
    >
  </PmBadge>
</template>

<style scoped>
.gl-pill {
  flex: none;
  width: fit-content;
}
.gl-pill__text {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  white-space: nowrap;
}
.gl-pill__icon {
  flex: none;
}
</style>
