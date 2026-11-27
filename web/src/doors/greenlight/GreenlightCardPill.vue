<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResourceGreenlight } from '@/api/generated/prodmee'
import { PmBadge, statusEntry, type StatusKey } from '@/shared/design-system'

/*
 * P3 walk F7: a project's greenlight status on its board card and its Projects list row, as a pill
 * from the status table (`passed` reads "Not approved"), sized to its word; the stage is its
 * tooltip. Nothing when the project has no pipeline, or the card is not the project's own company's
 * (the API sends null then).
 */
const props = defineProps<{ greenlight: ProjectResourceGreenlight }>()
const { t } = useI18n()

const status = computed<StatusKey | null>(() => {
  const key = props.greenlight ? (`greenlight.${props.greenlight.status}` as StatusKey) : null
  return key && statusEntry(key) ? key : null
})
const stage = computed(() =>
  props.greenlight?.stage ? t(`greenlight.stages.${props.greenlight.stage}`) : undefined,
)
</script>

<template>
  <PmBadge
    v-if="status"
    :status="status"
    class="gl-card-pill"
    :title="stage"
    data-test="card-greenlight"
    ><span class="visually-hidden">{{ `${t('greenlight.card.label')} ` }}</span
    >{{ t(statusEntry(status)!.label) }}</PmBadge
  >
</template>

<style scoped>
.gl-card-pill {
  flex: none;
  align-self: flex-start;
  justify-self: start;
  width: fit-content;
}
</style>
