<script setup lang="ts">
import { computed, ref } from 'vue'
import { Gavel } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { v1GreenlightStart } from '@/api/generated/prodmee'
import { PmButton, useConfirm, useToast } from '@/shared/design-system'
import GreenlightPill from './GreenlightPill.vue'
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
 *
 * Where: on desktop in the header tools after Back; on phones in the header card beside the stage
 * pill (`size="sm"`), whole, because the phone's top bar holds only the four icon tools beside the
 * page title (TD-073): a fifth squeezed the title to nothing (CH-007, found in its screenshots).
 *
 * CH-011 X6 (Pedram 2026-12-06): on the project page the status pill-button is as tall as Edit and
 * Archive (the control height), on desktop and phone; on cards and the list it stays a pill
 * (GreenlightCardPill). On phones the top bar's icon tools are the small control height (32px,
 * PmPageHeader), so there the pill-button and the start button take `size="sm"` too.
 * CH-011 X8a: "Start greenlight" asks first ("Start the greenlight process for <project>?", Start or
 * Cancel); nothing is created on Cancel.
 */
const props = withDefaults(
  defineProps<{ projectId: string; answer: PipelineAnswer | null; size?: 'md' | 'sm' }>(),
  { size: 'md' },
)
const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const busy = ref(false)
const confirm = useConfirm()

const status = computed(() => props.answer?.pipeline?.status ?? null)
const statusWord = computed(() => (status.value ? t(`greenlight.statuses.${status.value}`) : ''))

async function start(): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.button.confirmTitle'),
    message: t('greenlight.button.confirm', { project: props.answer?.project.title ?? '' }),
    confirmLabel: t('greenlight.button.confirmLabel'),
  })
  if (!ok) return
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
  <RouterLink
    v-if="status"
    class="gl-button"
    :class="{ 'gl-button--sm': size === 'sm' }"
    :to="{ name: 'greenlight-pipeline', params: { projectId } }"
    :aria-label="t('greenlight.button.open', { status: statusWord })"
    :title="t('greenlight.button.open', { status: statusWord })"
    data-test="project-greenlight"
  >
    <GreenlightPill
      :status="status"
      class="gl-button__pill"
      data-test="project-greenlight-status"
    />
  </RouterLink>
  <PmButton
    v-else-if="answer?.can.start"
    :icon="Gavel"
    variant="soft"
    :size="size"
    :loading="busy"
    data-test="project-greenlight-start"
    @click="start"
    >{{ t('greenlight.button.start') }}</PmButton
  >
</template>

<style scoped>
/* The status pill as a button: the pill's own look, a pointer, the system's focus ring. */
.gl-button {
  display: inline-flex;
  align-items: stretch;
  min-height: var(--control-h);
  border-radius: var(--r-pill);
  text-decoration: none;
  cursor: pointer;
}
.gl-button--sm {
  min-height: var(--control-h-sm);
}
.gl-button__pill {
  padding-inline: var(--sp-4);
}
.gl-button:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
