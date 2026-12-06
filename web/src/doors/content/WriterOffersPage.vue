<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ArrowLeftRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1MeOffersIndex, type OfferResource } from '@/api/generated/prodmee'
import { PmEmptyState, PmNotice, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import OfferList from './OfferList.vue'

/*
 * P4 run 2: Offers, the writer's (prototype wOffersHTML, N5226–5240): every offer on the writer's
 * stories, those needing a reply first (highlighted); each row opens the offer room.
 */
const { t } = useI18n()
const offers = ref<OfferResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')

onMounted(async () => {
  const response = await v1MeOffersIndex()
  if (response.status !== 200) {
    state.value = 'error'
    return
  }
  offers.value = response.data.data
  state.value = 'ready'
})
</script>

<template>
  <div class="woffers">
    <PmPageHeader
      :title="t('writer.offers.title')"
      :count="state === 'ready' ? String(offers.length) : undefined"
    />
    <PmSkeleton v-if="state === 'loading'" :lines="3" />
    <PmNotice v-else-if="state === 'error'" tone="error" data-test="writer-offers-error">{{
      t('writer.offers.loadFailed')
    }}</PmNotice>
    <PmEmptyState
      v-else-if="offers.length === 0"
      :icon="ArrowLeftRight"
      :title="t('writer.offers.emptyTitle')"
      :text="t('writer.offers.emptyText')"
      data-test="writer-offers-empty"
    />
    <OfferList
      v-else
      :offers="offers"
      side="writer"
      :to="(o) => ({ name: 'write-offer', params: { offerId: o.id } })"
    />
  </div>
</template>

<style scoped>
.woffers {
  display: grid;
  gap: var(--sp-5);
}
</style>
