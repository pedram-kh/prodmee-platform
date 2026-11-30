<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ProjectResourceGreenlight } from '@/api/generated/prodmee'
import GreenlightPill from './GreenlightPill.vue'

/*
 * P3 walk F7: a project's greenlight status on its board card and its Projects list row. CH-009 F10:
 * it names itself ("Greenlight · In progress", the gavel; GreenlightPill), from the one status table
 * (`passed` reads "Not approved"); the stage is its tooltip. Nothing when the project has no pipeline,
 * or the card is not the project's own company's (the API sends null then).
 */
const props = defineProps<{ greenlight: ProjectResourceGreenlight; compact?: boolean }>()
const { t } = useI18n()

const stage = computed(() =>
  props.greenlight?.stage ? t(`greenlight.stages.${props.greenlight.stage}`) : undefined,
)
</script>

<template>
  <GreenlightPill
    v-if="greenlight"
    :status="greenlight.status"
    :compact="compact"
    :title="stage"
    class="gl-card-pill"
    data-test="card-greenlight"
  />
</template>

<style scoped>
.gl-card-pill {
  align-self: flex-start;
  justify-self: start;
}
</style>
