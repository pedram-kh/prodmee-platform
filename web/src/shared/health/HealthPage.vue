<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1Health, type V1Health200Data } from '@/api/generated/prodmee'
import { PmBadge, PmButton, PmNotice, PmSpinner } from '@/shared/design-system'
import CenteredPage from '@/shared/layout/CenteredPage.vue'

const { t, locale } = useI18n()

// 200 and 503 both carry the same report (04-API-DESIGN, "Health endpoint").
type HealthReport = V1Health200Data

type State =
  { kind: 'loading' } | { kind: 'unreachable' } | { kind: 'report'; report: HealthReport }

const state = ref<State>({ kind: 'loading' })
const checkKeys = ['database', 'redis', 'storage'] as const

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    const response = await v1Health()
    // The generated type lists only 200 and 503. Any other status (a proxy error, say) is
    // treated as the API being unreachable rather than trusted as a report.
    const status: number = response.status
    state.value =
      status === 200 || status === 503
        ? { kind: 'report', report: response.data.data }
        : { kind: 'unreachable' }
  } catch {
    state.value = { kind: 'unreachable' }
  }
}

watch(
  locale,
  (value) => {
    document.documentElement.lang = value
  },
  { immediate: true },
)

onMounted(load)
</script>

<template>
  <CenteredPage :title="t('health.title')" :status-link="false">
    <section class="health" aria-live="polite">
      <PmSpinner v-if="state.kind === 'loading'" :label="t('health.loading')" data-test="loading" />

      <PmNotice v-else-if="state.kind === 'unreachable'" tone="error" data-test="unreachable">
        {{ t('health.unreachable') }}
      </PmNotice>

      <template v-else>
        <PmNotice :tone="state.report.status === 'ok' ? 'ok' : 'error'" data-test="overall">
          {{ t(`health.overall.${state.report.status}`) }}
        </PmNotice>
        <ul class="health__checks">
          <li v-for="key in checkKeys" :key="key" class="health__check" :data-test="`check-${key}`">
            <span>{{ t(`health.check.${key}`) }}</span>
            <PmBadge :tone="state.report.checks[key] === 'ok' ? 'ok' : 'red'" dot>
              {{ t(`health.status.${state.report.checks[key]}`) }}
            </PmBadge>
          </li>
        </ul>
      </template>
    </section>

    <PmButton data-test="retry" :disabled="state.kind === 'loading'" @click="load">
      {{ t('health.retry') }}
    </PmButton>
  </CenteredPage>
</template>

<style scoped>
.health {
  display: grid;
  gap: var(--sp-5);
}
.health__checks {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.health__check {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-4);
  padding: var(--sp-3) 0;
  border-bottom: var(--hairline) solid var(--border);
}
</style>
