<script setup lang="ts">
import { ref } from 'vue'
import { Sparkles } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsAutofillShow, v1ProjectsAutofillStart } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmNotice } from '@/shared/design-system'

/*
 * Auto-fill from documents on the edit page (P2-03 D9; prototype 2542-2546, 2642-2687): a button,
 * never automatic. The server reads up to three of the project's documents (the pitch deck first)
 * and suggests the fields still empty; the page fills only fields still empty in the form, and the
 * person reviews and saves. The owner company's own people only (C3).
 */
const emit = defineEmits<{ fill: [fields: Record<string, string>] }>()
const props = defineProps<{ projectId: string; filled: number }>()
const { t } = useI18n()

const phase = ref<'idle' | 'running' | 'done' | 'error'>('idle')
const message = ref('')
const skipped = ref<{ name: string; reason: string }[]>([])

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

async function run(): Promise<void> {
  phase.value = 'running'
  message.value = ''
  skipped.value = []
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
          skipped?: { name: string; reason: string }[]
          reason?: string
        }
      }
    ).data
    if (data.status === 'ready') {
      skipped.value = data.skipped ?? []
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
    <ul
      v-if="phase === 'done' && skipped.length"
      class="autofill__skipped"
      data-test="autofill-skipped"
    >
      <li v-for="s in skipped" :key="s.name">
        {{
          t('autofill.skipped', { name: s.name, reason: t(`sicala.documents.reasons.${s.reason}`) })
        }}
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
