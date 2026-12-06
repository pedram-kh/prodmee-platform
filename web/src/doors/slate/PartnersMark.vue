<script setup lang="ts">
import { computed } from 'vue'
import { Handshake } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

/*
 * CH-011 X9 (Pedram 2026-12-06; DESIGN-SYSTEM §12): a small partner icon beside the production-type
 * tag when a partner company is actively on the project, with the partners' names as its title and
 * its accessible name. The API sends the names to the project's own company only.
 */
const props = defineProps<{ partners: { id: string; name: string }[] }>()
const { t } = useI18n()
const label = computed(() =>
  t('slate.card.partners', { names: props.partners.map((p) => p.name).join(', ') }),
)
</script>

<template>
  <span class="partners" role="img" :title="label" :aria-label="label" data-test="partners-mark">
    <Handshake :size="14" aria-hidden="true" />
  </span>
</template>

<style scoped>
.partners {
  display: inline-flex;
  flex: none;
  align-items: center;
  color: var(--text2);
}
</style>
