<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'

import type { OfferResource } from '@/api/generated/prodmee'
import { PmBadge } from '@/shared/design-system'
import { producerPill, useDealLabels, writerPill, yoursFirst } from './deals'

/*
 * P4 run 2: a list of offers as rows (prototype .deal-row, N814–816; ctOffersViewHTML N5002–5010,
 * wOffersHTML N5226–5240): the story's title, the other side (the writer's pen name, or the
 * company), the deal type and the status pill. The ones waiting for the viewer come first and are
 * highlighted. Each row opens the offer's room.
 */
const props = defineProps<{
  offers: OfferResource[]
  side: 'producer' | 'writer'
  to: (offer: OfferResource) => RouteLocationRaw
}>()
const { t } = useI18n()
const labels = useDealLabels()

const pill = (o: OfferResource) => (props.side === 'producer' ? producerPill(o) : writerPill(o))
const meta = (o: OfferResource) =>
  props.side === 'producer'
    ? t('content.deals.mine.writer', { name: o.penName })
    : t('writer.offers.from', { company: o.companyName })
</script>

<template>
  <ul class="offers" data-test="offer-list">
    <li v-for="o in yoursFirst(offers)" :key="o.id">
      <RouterLink
        :to="to(o)"
        class="offers__row"
        :class="{ 'offers__row--yours': o.yourTurn }"
        data-test="offer-row"
        :data-offer="o.id"
        :data-status="o.status"
      >
        <span class="offers__main">
          <span class="offers__title" data-test="offer-title">{{ o.storyTitle }}</span>
          <span class="offers__meta" data-test="offer-meta">{{ meta(o) }}</span>
        </span>
        <span class="offers__type" data-test="offer-type">{{ labels.dealType(o.dealType) }}</span>
        <PmBadge :status="pill(o)" data-test="offer-pill" />
      </RouterLink>
    </li>
  </ul>
</template>

<style scoped>
.offers {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.offers__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3) var(--sp-4);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r);
  background: var(--card);
  color: inherit;
  text-decoration: none;
  transition: border-color var(--t-fast);
}
.offers__row:hover {
  border-color: var(--border2);
}
.offers__row:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
/* Waiting for you (prototype .deal-row.needs): the warning line and its tint. */
.offers__row--yours,
.offers__row--yours:hover {
  border-color: var(--warn-line);
  background: var(--warn-glow);
}
.offers__main {
  display: grid;
  flex: 1 1 12rem;
  gap: var(--sp-1);
  min-width: 0;
}
.offers__title {
  overflow-wrap: anywhere;
  font-weight: var(--fw-semibold);
}
.offers__meta {
  color: var(--text2);
  font-size: var(--fs-sm);
}
.offers__type {
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-semibold);
}
/*
 * P4 run 3 (axe in the run 3 e2e): on a row waiting for you the red label on the warning tint is
 * 4.22:1, under AA for small text; there it takes the text colour.
 */
.offers__row--yours .offers__type {
  color: var(--text);
}
</style>
