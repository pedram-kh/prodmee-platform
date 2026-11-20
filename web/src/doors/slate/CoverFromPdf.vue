<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsCoverFromPage,
  v1ProjectsDocumentsIndex,
  v1ProjectsDocumentsPages,
  type DocumentResource,
} from '@/api/generated/prodmee'
import { PmSelect, PmSkeleton, useToast, type SelectOption } from '@/shared/design-system'

/*
 * A cover from a page of one of the project's PDFs (P2-06 C-S6, QC6 = C): choose the PDF, then a
 * page from its thumbnails (the first 24, rendered by the server the first time). The page is made
 * into the cover in the background, through the same checks as an uploaded image.
 */
const props = defineProps<{ projectId: string }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()

const pdfs = ref<DocumentResource[]>([])
const chosen = ref('')
const pages = ref<{ page: number; url: string }[]>([])
const state = ref<'idle' | 'rendering' | 'ready' | 'unavailable'>('idle')
const saving = ref<number | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined

onMounted(async () => {
  const response = await v1ProjectsDocumentsIndex(props.projectId)
  if (response.status !== 200) return
  pdfs.value = response.data.data.filter(
    (d) =>
      d.kind === 'pdf' &&
      d.status === 'ready' &&
      d.reading !== 'protected' &&
      d.reading !== 'unreadable',
  )
})
onUnmounted(() => clearTimeout(timer))

const options = computed<SelectOption[]>(() => [
  { value: '', label: t('cover.fromPdf.choose'), disabled: true },
  ...pdfs.value.map((d) => ({ value: d.id, label: d.label ?? d.name ?? d.id })),
])

async function load(attempt = 0): Promise<void> {
  clearTimeout(timer)
  if (!chosen.value) return
  const response = await v1ProjectsDocumentsPages(props.projectId, chosen.value)
  if (response.status !== 200) {
    state.value = 'unavailable'
    return
  }
  state.value = response.data.data.status as typeof state.value
  pages.value = response.data.data.pages
  if (state.value === 'rendering' && attempt < 30) timer = setTimeout(() => load(attempt + 1), 1500)
}

function pick(value: string): void {
  chosen.value = value
  pages.value = []
  state.value = 'rendering'
  void load()
}

async function use(page: number): Promise<void> {
  saving.value = page
  const response = await v1ProjectsCoverFromPage(props.projectId, {
    documentId: chosen.value,
    page,
  })
  saving.value = null
  if (response.status === 202) {
    toast.show(t('cover.fromPdf.started'), 'ok')
    emit('changed')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div v-if="pdfs.length" class="cover-pdf" data-test="cover-from-pdf">
    <h3 class="cover-pdf__title">{{ t('cover.fromPdf.title') }}</h3>
    <PmSelect
      :model-value="chosen"
      :options="options"
      :aria-label="t('cover.fromPdf.choose')"
      data-test="cover-pdf-select"
      @update:model-value="pick"
    />
    <PmSkeleton v-if="state === 'rendering'" :lines="2" />
    <p v-else-if="state === 'unavailable'" class="cover-pdf__note">
      {{ t('cover.fromPdf.unavailable') }}
    </p>
    <ul v-else-if="pages.length" class="cover-pdf__pages" data-test="cover-pdf-pages">
      <li v-for="p in pages" :key="p.page">
        <button
          type="button"
          class="cover-pdf__page"
          :disabled="saving !== null"
          :aria-label="t('cover.fromPdf.use', { page: p.page })"
          :data-test="`cover-pdf-page-${p.page}`"
          @click="use(p.page)"
        >
          <img :src="p.url" :alt="t('cover.fromPdf.page', { page: p.page })" loading="lazy" />
          <span class="cover-pdf__number mono">{{ p.page }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.cover-pdf {
  display: grid;
  gap: var(--sp-3);
}
.cover-pdf__title {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  font-weight: var(--fw-bold);
}
.cover-pdf__note {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.cover-pdf__pages {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(var(--thumb-w), 1fr));
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.cover-pdf__page {
  display: grid;
  gap: var(--sp-1);
  width: 100%;
  padding: var(--sp-1);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: var(--card);
  cursor: pointer;
}
.cover-pdf__page:focus-visible {
  border-color: var(--red);
}
.cover-pdf__page:hover:not(:disabled) {
  border-color: var(--red);
}
.cover-pdf__page img {
  width: 100%;
  height: auto;
}
.cover-pdf__number {
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
