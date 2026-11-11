<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1Health, type V1Health200Data } from '@/api/generated/prodmee'
import { SUPPORTED_LOCALES, type AppLocale } from '@/i18n'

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

function setLocale(next: AppLocale): void {
  locale.value = next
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
  <main class="health">
    <header class="health__header">
      <p class="health__brand">
        {{ t('app.name') }}
      </p>
      <div class="health__locales" role="group" :aria-label="t('locale.label')">
        <button
          v-for="code in SUPPORTED_LOCALES"
          :key="code"
          type="button"
          :lang="code"
          :aria-pressed="locale === code"
          :data-test="`locale-${code}`"
          @click="setLocale(code)"
        >
          {{ t(`locale.${code}`) }}
        </button>
      </div>
    </header>

    <h1>{{ t('health.title') }}</h1>

    <section aria-live="polite">
      <p v-if="state.kind === 'loading'" data-test="loading">
        {{ t('health.loading') }}
      </p>

      <p
        v-else-if="state.kind === 'unreachable'"
        class="health__overall health__overall--failing"
        data-test="unreachable"
      >
        {{ t('health.unreachable') }}
      </p>

      <template v-else>
        <p
          class="health__overall"
          :class="`health__overall--${state.report.status}`"
          data-test="overall"
        >
          {{ t(`health.overall.${state.report.status}`) }}
        </p>
        <ul class="health__checks">
          <li v-for="key in checkKeys" :key="key" :data-test="`check-${key}`">
            <span>{{ t(`health.check.${key}`) }}</span>
            <strong :class="`health__status--${state.report.checks[key]}`">
              {{ t(`health.status.${state.report.checks[key]}`) }}
            </strong>
          </li>
        </ul>
      </template>
    </section>

    <button
      type="button"
      class="health__retry"
      data-test="retry"
      :disabled="state.kind === 'loading'"
      @click="load"
    >
      {{ t('health.retry') }}
    </button>
  </main>
</template>

<style scoped>
/* Neutral placeholder styling; the design system is ported in phase 1. */
.health {
  max-width: 40rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  font-family: system-ui, sans-serif;
  color: #1a1a1a;
}
.health__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.health__brand {
  font-weight: 700;
}
.health__locales {
  display: flex;
  gap: 0.5rem;
}
.health__locales button,
.health__retry {
  padding: 0.4rem 0.8rem;
  border: 1px solid #888;
  border-radius: 6px;
  background: #fff;
  cursor: pointer;
  font: inherit;
}
.health__locales button[aria-pressed='true'] {
  background: #1a1a1a;
  color: #fff;
}
.health__overall {
  font-weight: 600;
}
.health__overall--ok,
.health__status--ok {
  color: #146c2e;
}
.health__overall--failing,
.health__status--failing {
  color: #b3261e;
}
.health__checks {
  list-style: none;
  padding: 0;
}
.health__checks li {
  display: flex;
  justify-content: space-between;
  padding: 0.6rem 0;
  border-bottom: 1px solid #ddd;
}
.health__retry {
  margin-top: 1.5rem;
}
button:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
