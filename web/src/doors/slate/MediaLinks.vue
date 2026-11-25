<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { Link2, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsMediaLinksDestroy,
  v1ProjectsMediaLinksIndex,
  v1ProjectsMediaLinksStore,
  type LinkResource,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { PmButton, PmField, PmIcon, PmInput, useToast } from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * Viewing links of post-production or delivery (P2-05, DB-6; prototype 3863–3896): Frame.io, Vimeo or
 * Drive links to cuts and deliverables, opened in a new tab without a referrer. Those who manage the
 * project's documents add and remove them.
 */
const props = defineProps<{ project: ProjectDetailResource; collection: 'post' | 'delivery' }>()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const links = ref<LinkResource[]>([])
const form = reactive({ label: '', url: '' })

function host(url: string): string {
  try {
    return new URL(url).host
  } catch {
    return url
  }
}

async function load(): Promise<void> {
  const response = await v1ProjectsMediaLinksIndex(props.project.id, {
    collection: props.collection,
  })
  if (response.status === 200) links.value = response.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function add(): Promise<void> {
  fields.clear()
  const response = await v1ProjectsMediaLinksStore(props.project.id, {
    collection: props.collection,
    label: form.label.trim() || null,
    url: form.url.trim(),
  })
  if (response.status === 200) {
    links.value = response.data.data
    Object.assign(form, { label: '', url: '' })
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(id: string): Promise<void> {
  const response = await v1ProjectsMediaLinksDestroy(props.project.id, id)
  if (response.status === 200) links.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="depth__group" :data-test="`media-links-${collection}`">
    <h3 class="depth__subtitle">{{ t('media.links') }} · {{ links.length }}</h3>
    <ul v-if="links.length" class="depth__list">
      <li v-for="link in links" :key="link.id" class="depth__row" data-test="media-link">
        <PmIcon :icon="Link2" size="sm" />
        <a :href="link.url" target="_blank" rel="noopener noreferrer" class="depth__grow">
          <span class="depth__name">{{ link.label ?? link.url }}</span>
          <span class="depth__meta mono">{{ host(link.url) }}</span>
        </a>
        <PmButton
          v-if="project.can.manageDocuments"
          size="sm"
          variant="ghost"
          :icon="X"
          icon-only
          :label="t('slate.links.remove', { label: link.label ?? host(link.url) })"
          data-test="media-link-remove"
          @click="remove(link.id)"
        />
      </li>
    </ul>
    <p v-else class="depth__empty">{{ t('media.noLinks') }}</p>
    <form
      v-if="project.can.manageDocuments"
      class="depth__add"
      :data-test="`media-link-form-${collection}`"
      @submit.prevent="add"
    >
      <PmField :label="t('slate.links.label')" :error="fields.error('label')">
        <PmInput
          v-model="form.label"
          :placeholder="t('media.linkHint')"
          data-test="media-link-label"
        />
      </PmField>
      <PmField :label="t('slate.links.url')" :error="fields.error('url')" required>
        <PmInput
          v-model="form.url"
          inputmode="url"
          placeholder="https://…"
          data-test="media-link-url"
        />
      </PmField>
      <PmButton type="submit" data-test="media-link-add">{{ t('slate.links.add') }}</PmButton>
    </form>
  </div>
</template>

<style src="./depth.css"></style>
