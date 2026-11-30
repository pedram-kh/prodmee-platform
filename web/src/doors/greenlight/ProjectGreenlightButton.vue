<script setup lang="ts">
import { computed, ref } from 'vue'
import { Gavel } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { v1GreenlightStart } from '@/api/generated/prodmee'
import { PmBadge, PmButton, useToast } from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import { apiMessage, type PipelineAnswer } from './types'

/*
 * CH-007 F6 (Pedram 2026-11-30; prototype L2478–L2480): Greenlight is not a project tab. In the
 * project page's header tools: "Start greenlight" when the project has none and this person may
 * start one (the API's `can.start`: one of the project's own company who sees it, not archived);
 * otherwise, once a pipeline exists, its status as a pill-button that opens the pipeline on its own
 * page (`/greenlight/:projectId`, the one pipeline page for everyone who may view it). Nothing
 * starts by itself: starting is this button, then the pipeline page opens. Never the page's
 * primary (Share with client stays the one primary, §6).
 *
 * The page passes `answer` only for the project's own company (an internal audience, not a shared
 * project); for anyone else it is null and nothing is shown.
 */
const props = defineProps<{ projectId: string; answer: PipelineAnswer | null }>()
const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const busy = ref(false)
// On phones "Start greenlight" shows its icon only, as Edit and Archive do (TD-073), so the header's
// tools fit beside the bell; its name stays for screen readers and as its tooltip.
const isPhone = useIsPhone()

const status = computed(() => props.answer?.pipeline?.status ?? null)
const statusWord = computed(() => (status.value ? t(`greenlight.statuses.${status.value}`) : ''))

async function start(): Promise<void> {
  busy.value = true
  try {
    const response = await v1GreenlightStart(props.projectId)
    if (response.status === 201) {
      toast.show(t('greenlight.pipeline.started'), 'ok')
      await router.push({ name: 'greenlight-pipeline', params: { projectId: props.projectId } })
    } else {
      toast.show(apiMessage(response.data) ?? t('greenlight.button.startFailed'), 'error')
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <!-- Phones: the gavel as an icon button, its status in its name and tooltip (the pill does not
       fit beside the bell; as Edit and Archive, TD-073). -->
  <PmButton
    v-if="status && isPhone"
    :icon="Gavel"
    icon-only
    :label="t('greenlight.button.open', { status: statusWord })"
    :to="{ name: 'greenlight-pipeline', params: { projectId } }"
    data-test="project-greenlight"
  />
  <RouterLink
    v-else-if="status"
    class="gl-button"
    :to="{ name: 'greenlight-pipeline', params: { projectId } }"
    :aria-label="t('greenlight.button.open', { status: statusWord })"
    :title="t('greenlight.button.open', { status: statusWord })"
    data-test="project-greenlight"
  >
    <PmBadge :status="`greenlight.${status}`" data-test="project-greenlight-status" />
  </RouterLink>
  <PmButton
    v-else-if="answer?.can.start"
    :icon="Gavel"
    variant="soft"
    :loading="busy"
    :icon-only="isPhone"
    :label="isPhone ? t('greenlight.button.start') : undefined"
    data-test="project-greenlight-start"
    @click="start"
    >{{ isPhone ? '' : t('greenlight.button.start') }}</PmButton
  >
</template>

<style scoped>
/* The status pill as a button: the pill's own look, a pointer, the system's focus ring. */
.gl-button {
  display: inline-flex;
  align-items: center;
  min-height: var(--control-h);
  border-radius: var(--r-pill);
  text-decoration: none;
  cursor: pointer;
}
.gl-button:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
