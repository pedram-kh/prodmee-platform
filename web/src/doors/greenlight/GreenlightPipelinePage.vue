<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowUpRight, ChevronLeft } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { useSlateLabels } from '@/doors/slate/labels'
import { useCompanyStore } from '@/shared/company/companyStore'
import { PmButton, PmPageHeader } from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import GreenlightPipeline from './GreenlightPipeline.vue'
import type { PipelineAnswer } from './types'

/*
 * P3 (P4 = A, C1): a project's pipeline on its own page. CH-007 F6: the one pipeline page, for
 * everyone who may view it (the project page's Greenlight button opens it; approvers and committee
 * members not on the project come here too: its project page is a 404 for them). The header shows the project's
 * title, format and genre, nothing else of it. Those who may open the project get a link to it.
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const labels = useSlateLabels()
const company = useCompanyStore()
const isPhone = useIsPhone()

const projectId = computed(() => String(route.params.projectId ?? ''))
const answer = ref<PipelineAnswer | null>(null)
const facts = computed(() => {
  const p = answer.value?.project
  if (!p) return ''
  return [labels.format(p.format), labels.genre(p.genre)].filter(Boolean).join(' · ')
})
watch(projectId, () => (answer.value = null))
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void router.replace({ name: 'greenlight' })
  },
)
</script>

<template>
  <div class="glpage">
    <PmPageHeader :title="answer?.project.title ?? t('greenlight.title')">
      <template #actions>
        <!-- CH-007 F6: on phones the icons only, as the project page's tools (TD-073), so they fit
             beside the bell; each keeps its name for screen readers and as its tooltip. -->
        <PmButton
          :icon="ChevronLeft"
          :to="{ name: 'greenlight' }"
          :icon-only="isPhone"
          :label="isPhone ? t('greenlight.page.backToList') : undefined"
          data-test="gl-page-back"
          >{{ isPhone ? '' : t('greenlight.page.backToList') }}</PmButton
        >
        <PmButton
          v-if="answer?.can.openProject"
          :icon="ArrowUpRight"
          :to="{ name: 'project', params: { projectId } }"
          :icon-only="isPhone"
          :label="isPhone ? t('greenlight.page.openProject') : undefined"
          data-test="gl-page-open-project"
          >{{ isPhone ? '' : t('greenlight.page.openProject') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <p v-if="facts" class="glpage__facts" data-test="gl-page-facts">{{ facts }}</p>
    <GreenlightPipeline :key="projectId" :project-id="projectId" @change="answer = $event" />
  </div>
</template>

<style scoped>
.glpage {
  display: grid;
  /*
   * CH-007 F6 (found by the phone e2e): the one pipeline page for everyone, so it holds what the
   * project tab held. Its column is the page's width, never the content's (an auto track grows to
   * the widest piece and the phone's page scrolls sideways, widening the layout for the dialogs).
   */
  grid-template-columns: minmax(0, 1fr);
  gap: var(--sp-5);
  min-width: 0;
}
.glpage__facts {
  margin: 0;
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
</style>
