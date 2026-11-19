<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { ProjectDetailResource } from '@/api/generated/prodmee'
import MediaLinks from './MediaLinks.vue'
import ProjectDocuments from './ProjectDocuments.vue'

/*
 * Post-production or Delivery (P2-05 B-S6; prototype 3863–3896, 2596–2597): viewing links, documents
 * (QC reports, delivery schedules) and videos (MP4 and MOV screeners of up to 5 GB, uploaded in parts
 * and played in the page). For the company and its partners only (QB8 = B): the page never shows
 * this section to an external. Full masters stay out (a tech-debt row).
 */
defineProps<{ project: ProjectDetailResource; collection: 'post' | 'delivery' }>()
const { t } = useI18n()
</script>

<template>
  <section class="depth" :data-test="`media-${collection}`">
    <div class="depth__head">
      <h2 class="depth__title mono">{{ t(`media.titles.${collection}`) }}</h2>
    </div>
    <p class="depth__hint">{{ t('media.hint') }}</p>
    <MediaLinks :project="project" :collection="collection" />
    <ProjectDocuments :project="project" :section="collection" :heading="t('media.files')" />
  </section>
</template>

<style src="./depth.css"></style>
