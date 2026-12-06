<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { OfferResource } from '@/api/generated/prodmee'
import { PmCard } from '@/shared/design-system'
import { useContentLabels } from './content'
import { useDealLabels } from './deals'

/*
 * P4 run 2: a deal's header (prototype .dl-sub-row, N5030 and N5260): the story's format and genre
 * and its title, the writer's pen name and the company, the deal type, exclusive or not, and the
 * window in months.
 */
defineProps<{ offer: OfferResource }>()
const { t } = useI18n()
const content = useContentLabels()
const labels = useDealLabels()
</script>

<template>
  <PmCard>
    <p class="summary__line">
      {{
        [content.format(offer.storyFormat), content.genre(offer.storyGenre)]
          .filter(Boolean)
          .join(' · ')
      }}
    </p>
    <dl class="summary" data-test="deal-summary">
      <div>
        <dt>{{ t('content.deals.room.writer') }}</dt>
        <dd data-test="deal-pen-name">{{ offer.penName }}</dd>
      </div>
      <div>
        <dt>{{ t('content.deals.room.company') }}</dt>
        <dd data-test="deal-company">{{ offer.companyName }}</dd>
      </div>
      <div>
        <dt>{{ t('content.deals.room.dealType') }}</dt>
        <dd data-test="deal-type">{{ labels.dealType(offer.dealType) }}</dd>
      </div>
      <div>
        <dt>{{ t('content.deals.room.window') }}</dt>
        <dd data-test="deal-window">
          {{
            [
              offer.exclusive
                ? t('content.deals.room.exclusive')
                : t('content.deals.room.notExclusive'),
              t('content.deals.room.months', { count: offer.termMonths }, offer.termMonths),
            ].join(' · ')
          }}
        </dd>
      </div>
    </dl>
  </PmCard>
</template>

<style scoped>
.summary__line {
  margin: 0 0 var(--sp-4);
  color: var(--red-text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-medium);
}
.summary {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
  gap: var(--sp-4);
  margin: 0;
}
.summary dt {
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.summary dd {
  margin: var(--sp-1) 0 0;
  font-weight: var(--fw-semibold);
  overflow-wrap: anywhere;
}
</style>
