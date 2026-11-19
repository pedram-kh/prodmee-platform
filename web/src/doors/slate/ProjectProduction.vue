<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { ProjectDetailResource } from '@/api/generated/prodmee'
import ProjectDocuments from './ProjectDocuments.vue'

/*
 * Production (P2-05 B-S5; prototype 3760–3851): the daily reports and the shooting plans.
 * Differs from the prototype (QB4 = B): dailies are a dated list, newest first, with no CURRENT;
 * shooting plans keep one current (pinned, else the newest), the others superseded. Removal by the
 * owner company's owners and admins only (QB5 = C). Externals read both.
 */
defineProps<{ project: ProjectDetailResource }>()
const { t } = useI18n()
</script>

<template>
  <div class="production" data-test="production">
    <ProjectDocuments :project="project" section="production" :heading="t('production.title')" />
  </div>
</template>
