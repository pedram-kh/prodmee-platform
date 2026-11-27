<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { PmBadge } from '@/shared/design-system'
import { fullDate, relativeTime } from '@/shared/time'
import { useGreenlight } from './context'
import type { LogEntry } from './types'

/*
 * P3: the decision log (the prototype's L6691–L6694, L6718–L6724), newest first: each decision with
 * its stage, tally, who and when, and its note. Once greenlit or not approved, the final decision
 * heads it. The whole log is shown (the prototype showed the last six).
 */
const { t, locale } = useI18n()
const { answer } = useGreenlight()

const p = computed(() => answer.value!.pipeline!)
const final = computed(() => p.value.status !== 'open')
const decisive = computed(() => p.value.log.find((e) => ['greenlit', 'rejected'].includes(e.event)))

function tally(e: LogEntry): string {
  if (!e.tally) return ''
  const parts = [t('greenlight.log.tally', { yes: e.tally.yes ?? 0, no: e.tally.no ?? 0 })]
  if (e.tally.abstain) parts.push(t('greenlight.log.abstain', { n: e.tally.abstain }))
  if (e.tally.closed_early) parts.push(t('greenlight.log.closedEarly'))
  return parts.join(' · ')
}
</script>

<template>
  <section class="gll" aria-labelledby="gl-log-title" data-test="gl-log">
    <h2 id="gl-log-title" class="gll__title">
      {{ final ? t('greenlight.log.final') : t('greenlight.log.title') }}
    </h2>
    <p v-if="final && decisive" class="gll__final" data-test="gl-log-final">
      <PmBadge :status="`greenlight.${p.status}`" />
      <span>
        {{
          t('greenlight.log.tally', { yes: decisive.tally?.yes ?? 0, no: decisive.tally?.no ?? 0 })
        }}
        · {{ relativeTime(decisive.createdAt, locale) }}
      </span>
    </p>
    <ol v-if="p.log.length" class="gll__list">
      <li v-for="e in p.log" :key="e.id" class="gll__entry" data-test="gl-log-entry">
        <p class="gll__line">
          <span class="gll__event">{{ t(`greenlight.events.${e.event}`) }}</span>
          <span class="gll__muted"
            >· {{ t(`greenlight.stages.${e.stage}`) }}
            <template v-if="e.round > 1"
              >· {{ t('greenlight.log.round', { n: e.round }) }}</template
            >
            <template v-if="tally(e)">· {{ tally(e) }}</template></span
          >
        </p>
        <p class="gll__muted">
          {{ e.actor?.name ?? t('greenlight.log.system') }} ·
          <time :datetime="e.createdAt" :title="fullDate(e.createdAt, locale)">{{
            relativeTime(e.createdAt, locale)
          }}</time>
        </p>
        <p v-if="e.note" class="gll__note">{{ e.note }}</p>
      </li>
    </ol>
    <p v-else class="gll__muted">{{ t('greenlight.log.empty') }}</p>
  </section>
</template>

<style scoped>
.gll {
  display: grid;
  gap: var(--sp-3);
}
.gll__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.gll__final {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text2);
}
.gll__list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.gll__entry {
  display: grid;
  gap: var(--sp-1);
  padding-left: var(--sp-3);
  border-left: var(--bw-top-accent) solid var(--border2);
}
.gll__line,
.gll__note {
  margin: 0;
  overflow-wrap: anywhere;
}
.gll__event {
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.gll__muted {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.gll__note {
  color: var(--text2);
  font-size: var(--fs-sm);
}
</style>
