<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Copy, ExternalLink, Link2, RefreshCw, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsShareLinkDestroy,
  v1ProjectsShareLinkRegenerate,
  v1ProjectsShareLinkShow,
  v1ProjectsShareLinkStore,
  v1ProjectsShareLinkUpdate,
  type ProjectDetailResource,
  type ShareLinkResource,
} from '@/api/generated/prodmee'
import {
  PmButton,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSkeleton,
  PmSwitch,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { fullDate } from '@/shared/time'
import { endOfLocalDay, localDate } from './shareDates'

/*
 * "Share with client" (P2-04; prototype 2184-2258): one link per project. The person sees exactly
 * what the client will see, turns documents on (off by default, C1), sets an optional expiry
 * (QA7 + PQ1 = A: empty is none), copies, previews (the real public page), makes a new link (the old
 * one stops at once) or stops sharing. The view count is a number and a time only (QA8).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const open = defineModel<boolean>('open', { required: true })
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()

const link = ref<ShareLinkResource | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref(false)
const expiry = ref('')
const today = computed(() => localDate(new Date()))

function take(next: ShareLinkResource | null): void {
  link.value = next
  expiry.value = next?.expiresAt ? localDate(new Date(next.expiresAt)) : ''
}

async function load(): Promise<void> {
  state.value = 'loading'
  const response = await v1ProjectsShareLinkShow(props.project.id)
  if (response.status === 200) {
    take(response.data.data)
    state.value = 'ready'
  } else if (response.status === 404) {
    take(null)
    state.value = 'ready'
  } else state.value = 'error'
}
watch(
  open,
  (value) => {
    if (value) void load()
  },
  { immediate: true },
)

type LinkAnswer = { status: number; data: unknown }
function linkOf(response: LinkAnswer): ShareLinkResource | null {
  return response.status === 200 || response.status === 201
    ? (response.data as { data: ShareLinkResource }).data
    : null
}

async function create(): Promise<void> {
  busy.value = true
  const next = linkOf(await v1ProjectsShareLinkStore(props.project.id, {}))
  busy.value = false
  if (next) take(next)
  else toast.show(t('errors.generic'), 'error')
}

async function change(body: {
  shareDocuments?: boolean
  expiresAt?: string | null
}): Promise<void> {
  busy.value = true
  const response = await v1ProjectsShareLinkUpdate(props.project.id, body)
  busy.value = false
  if (response.status === 200) {
    take(response.data.data)
    toast.show(t('share.saved'), 'ok')
  } else {
    take(link.value)
    toast.show(t('errors.generic'), 'error')
  }
}

const documents = computed({
  get: () => link.value?.shareDocuments ?? false,
  set: (value: boolean) => void change({ shareDocuments: value }),
})

function setExpiry(): void {
  const current = link.value?.expiresAt ? localDate(new Date(link.value.expiresAt)) : ''
  if (expiry.value === current) return
  if (expiry.value !== '' && expiry.value < today.value) {
    take(link.value)
    return
  }
  void change({ expiresAt: expiry.value === '' ? null : endOfLocalDay(expiry.value) })
}

async function copy(): Promise<void> {
  if (!link.value) return
  try {
    await navigator.clipboard.writeText(link.value.url)
    toast.show(t('share.copied'), 'ok')
  } catch {
    toast.show(t('share.copyFailed'), 'error')
  }
}

async function regenerate(): Promise<void> {
  const ok = await confirm({
    title: t('share.regenerateTitle'),
    message: t('share.regenerateConfirm'),
    confirmLabel: t('share.regenerate'),
  })
  if (!ok) return
  busy.value = true
  const next = linkOf(await v1ProjectsShareLinkRegenerate(props.project.id))
  busy.value = false
  if (next) {
    take(next)
    toast.show(t('share.regenerated'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

async function revoke(): Promise<void> {
  const ok = await confirm({
    title: t('share.revokeTitle'),
    message: t('share.revokeConfirm'),
    confirmLabel: t('share.revoke'),
    danger: true,
  })
  if (!ok) return
  busy.value = true
  const response = await v1ProjectsShareLinkDestroy(props.project.id)
  busy.value = false
  if (response.status === 204) {
    take(null)
    toast.show(t('share.revoked'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

const views = computed(() =>
  link.value && link.value.viewCount > 0 && link.value.lastViewedAt
    ? t(
        'share.views',
        { count: link.value.viewCount, when: fullDate(link.value.lastViewedAt, locale.value) },
        link.value.viewCount,
      )
    : t('share.noViews'),
)
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('share.title')"
    :description="t('share.description', { title: project.title })"
    data-test="share-dialog"
  >
    <PmSkeleton v-if="state === 'loading'" :lines="4" />
    <PmNotice v-else-if="state === 'error'" tone="error" data-test="share-error">{{
      t('share.loadFailed')
    }}</PmNotice>
    <div v-else class="share">
      <section class="share__sees" data-test="share-sees">
        <h3 class="share__label">{{ t('share.seesTitle') }}</h3>
        <p class="share__text">{{ t('share.sees') }}</p>
        <p class="share__text share__text--muted">{{ t('share.never') }}</p>
      </section>

      <template v-if="link">
        <PmField :label="t('share.url')">
          <PmInput :model-value="link.url" readonly data-test="share-url" />
        </PmField>
        <div class="share__row">
          <PmButton :icon="Copy" variant="primary" data-test="share-copy" @click="copy">{{
            t('share.copy')
          }}</PmButton>
          <a
            class="share__preview"
            :href="link.url"
            target="_blank"
            rel="noopener noreferrer"
            data-test="share-preview"
          >
            <ExternalLink :size="16" aria-hidden="true" />{{ t('share.preview') }}
          </a>
        </div>

        <div class="share__setting">
          <PmSwitch
            v-model="documents"
            :label="t('share.documents')"
            :busy="busy"
            data-test="share-documents"
          />
          <p class="share__hint">{{ t('share.documentsHint') }}</p>
        </div>

        <PmField :label="t('share.expiry')" :hint="t('share.expiryHint')">
          <PmInput
            v-model="expiry"
            type="date"
            :min="today"
            data-test="share-expiry"
            @change="setExpiry"
          />
        </PmField>

        <p class="share__views mono" data-test="share-views">{{ views }}</p>
      </template>
      <template v-else>
        <p class="share__text" data-test="share-off">{{ t('share.off') }}</p>
      </template>
    </div>

    <template #footer>
      <template v-if="state === 'ready' && link">
        <PmButton
          :icon="RefreshCw"
          :loading="busy"
          data-test="share-regenerate"
          @click="regenerate"
          >{{ t('share.regenerate') }}</PmButton
        >
        <PmButton
          :icon="Trash2"
          variant="danger"
          :loading="busy"
          data-test="share-revoke"
          @click="revoke"
          >{{ t('share.revoke') }}</PmButton
        >
      </template>
      <PmButton
        v-else-if="state === 'ready'"
        :icon="Link2"
        variant="primary"
        :loading="busy"
        data-test="share-create"
        @click="create"
        >{{ t('share.create') }}</PmButton
      >
    </template>
  </PmDialog>
</template>

<style scoped>
.share {
  display: grid;
  gap: var(--sp-5);
}
.share__sees {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--surface);
}
/* CH-001 final polish 9: the H4 title (15/20, 600, text-primary), no longer red capitals. */
.share__label {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.share__text {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  line-height: var(--lh-body);
}
.share__text--muted,
.share__hint,
.share__views {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.share__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-4);
}
.share__preview {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  color: var(--red-text);
  font-size: var(--fs-sm);
}
.share__setting {
  display: grid;
  gap: var(--sp-2);
}
</style>
