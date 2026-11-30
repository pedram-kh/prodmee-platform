<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { Sparkles } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsAutofillEstimate,
  v1ProjectsAutofillShow,
  v1ProjectsAutofillStart,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmNotice } from '@/shared/design-system'
import { documentCut, documentReason } from '@/shared/sicala/documentReason'
import { usd } from '@/shared/sicala/usd'

/*
 * Auto-fill from documents on the edit page (P2-03 D9; prototype 2542-2546, 2642-2687): a button,
 * never automatic. The server reads up to three of the project's documents (the pitch deck first)
 * and suggests the fields still empty; the page fills only fields still empty in the form, and the
 * person reviews and saves. The owner company's own people only (C3).
 */
const emit = defineEmits<{ fill: [fields: Record<string, string>] }>()
const props = defineProps<{ projectId: string; filled: number }>()
const { t, locale } = useI18n()

/** Re-walk fix X2: what was read, and every document not read once with its own reason. */
interface Skipped {
  id: string
  name: string
  reason: string
  pages?: number
  limit?: number
}
interface Cut {
  id: string
  name: string
  sent: number
  total: number
}

const phase = ref<'idle' | 'running' | 'done' | 'error'>('idle')
const message = ref('')
const read = ref<{ id: string; name: string }[]>([])
const skipped = ref<Skipped[]>([])
const cut = ref<Cut[]>([])

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

// P2-06 C-S4 (QC10 = A): before a large read, what reading the documents costs (as Sícala's panel).
// CH-007 F7: amounts only when the company sees Sícala's costs, else the share of the allowance.
const costNote = ref<{ first: number; cached: number } | { percent: number } | null>(null)
onMounted(async () => {
  const response = await v1ProjectsAutofillEstimate(props.projectId)
  if (response.status !== 200 || !response.data.data.large) return
  const { firstMicros, cachedMicros, percentOfAllowance } = response.data.data
  if (firstMicros !== undefined && cachedMicros !== undefined)
    costNote.value = { first: firstMicros, cached: cachedMicros }
  else if (typeof percentOfAllowance === 'number') costNote.value = { percent: percentOfAllowance }
})

async function run(): Promise<void> {
  phase.value = 'running'
  message.value = ''
  read.value = []
  skipped.value = []
  cut.value = []
  const started = await v1ProjectsAutofillStart(props.projectId)
  if (started.status !== 202) {
    return fail(errorCode(started.data) ?? 'failed')
  }
  const runId = (started.data as { data: { runId: string } }).data.runId
  for (let attempt = 0; attempt < 90; attempt++) {
    const reply = await v1ProjectsAutofillShow(props.projectId, runId)
    if (reply.status !== 200) return fail('failed')
    const data = (
      reply.data as unknown as {
        data: {
          status: string
          fields?: Record<string, string>
          read?: { id: string; name: string }[]
          skipped?: Skipped[]
          cut?: Cut[]
          reason?: string
        }
      }
    ).data
    if (data.status === 'ready') {
      read.value = data.read ?? []
      skipped.value = data.skipped ?? []
      cut.value = data.cut ?? []
      if (data.reason === 'no_documents') return fail('no_documents')
      emit('fill', data.fields ?? {})
      phase.value = 'done'
      return
    }
    if (data.status === 'failed') return fail(data.reason ?? 'failed')
    await sleep(2000)
  }
  fail('timeout')
}

function fail(reason: string): void {
  phase.value = 'error'
  message.value = t(`autofill.errors.${reason}`, t('autofill.errors.failed'))
}
</script>

<template>
  <section class="autofill" data-test="autofill">
    <div class="autofill__head">
      <h2 class="autofill__title">{{ t('autofill.title') }}</h2>
      <PmButton
        size="sm"
        :icon="Sparkles"
        :loading="phase === 'running'"
        data-test="autofill-run"
        @click="run"
        >{{ t('autofill.run') }}</PmButton
      >
    </div>
    <p class="autofill__text">{{ t('autofill.text') }}</p>
    <PmNotice v-if="costNote && phase === 'idle'" data-test="autofill-cost-note">{{
      'percent' in costNote
        ? t('sicala.cost.percentNote', { percent: costNote.percent })
        : t('sicala.cost.note', {
            first: usd(costNote.first, locale),
            cached: usd(costNote.cached, locale),
          })
    }}</PmNotice>
    <p v-if="phase === 'running'" class="autofill__status" role="status">
      {{ t('autofill.running') }}
    </p>
    <p
      v-else-if="phase === 'done'"
      class="autofill__status"
      role="status"
      data-test="autofill-done"
    >
      {{ filled > 0 ? t('autofill.filled', { count: filled }, filled) : t('autofill.nothing') }}
    </p>
    <p v-if="phase === 'done' && read.length" class="autofill__read" data-test="autofill-read">
      {{ t('autofill.read', { list: read.map((r) => r.name).join(', ') }) }}
    </p>
    <ul
      v-if="phase === 'done' && (skipped.length || cut.length)"
      class="autofill__skipped"
      data-test="autofill-skipped"
    >
      <li v-for="c in cut" :key="`cut-${c.id}`" data-test="autofill-cut">
        {{ t('sicala.documents.cut', { list: documentCut(t, locale, c) }) }}
      </li>
      <li v-for="s in skipped" :key="s.id">
        {{ t('autofill.skipped', { name: s.name, reason: documentReason(t, locale, s) }) }}
      </li>
    </ul>
    <PmNotice v-if="phase === 'error'" tone="error" data-test="autofill-error">{{
      message
    }}</PmNotice>
  </section>
</template>

<style scoped>
.autofill {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-4);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-md);
}
.autofill__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.autofill__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.autofill__text,
.autofill__read,
.autofill__status {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.autofill__skipped {
  margin: 0;
  padding-left: var(--sp-5);
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
