<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsCoverConfirm,
  v1ProjectsCoverDestroy,
  v1ProjectsCoverUpload,
  v1ProjectsCoverUploadState,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { PmImageUpload, useToast } from '@/shared/design-system'
import { useImageUpload } from '@/shared/files/useImageUpload'
import CoverFromPdf from './CoverFromPdf.vue'

/*
 * A project's cover on the edit page (P2-03, D8; prototype 2547-2553, 2632-2638): JPEG, PNG or WebP
 * up to 20 MB, made into the card's strip and the one-pager's hero. Those who manage the project's
 * documents set it; the owner company's people remove it (`can.removeCover`).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()

const upload = useImageUpload(
  {
    request: (body) => v1ProjectsCoverUpload(props.project.id, body),
    confirm: (id) => v1ProjectsCoverConfirm(props.project.id, id),
    poll: (id) => v1ProjectsCoverUploadState(props.project.id, id),
  },
  20 * 1024 * 1024,
)
const uploadError = computed(() =>
  upload.error.value ? t(`upload.errors.${upload.error.value}`) : null,
)

async function choose(file: File): Promise<void> {
  if (await upload.upload(file)) {
    toast.show(t('cover.saved'), 'ok')
    emit('changed')
  }
}

async function remove(): Promise<void> {
  const response = await v1ProjectsCoverDestroy(props.project.id)
  if (response.status === 204) {
    toast.show(t('cover.removed'), 'ok')
    emit('changed')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="cover-edit" data-test="cover-edit">
    <h2 class="cover-edit__title">{{ t('cover.title') }}</h2>
    <PmImageUpload
      shape="tile"
      :name="project.title"
      :src="project.cover?.card ?? null"
      :phase="upload.phase.value"
      :progress="upload.progress.value"
      :error="uploadError"
      :hint="t('cover.hint', { size: '20 MB' })"
      :choose-label="t('cover.upload')"
      :replace-label="t('cover.replace')"
      :remove-label="t('cover.remove')"
      :removable="project.can.removeCover"
      @select="choose"
      @cancel="upload.cancel"
      @remove="remove"
    />
    <CoverFromPdf
      v-if="project.can.manageDocuments"
      :project-id="project.id"
      @changed="emit('changed')"
    />
  </div>
</template>

<style scoped>
.cover-edit {
  display: grid;
  gap: var(--sp-3);
}
.cover-edit__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
</style>
