<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { ArrowLeftRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1ContentOffersIndex, type OfferResource } from '@/api/generated/prodmee'
import { PmEmptyState, PmNotice, PmSkeleton } from '@/shared/design-system'
import { useCompanyStore } from '@/shared/company/companyStore'
import OfferList from './OfferList.vue'

/*
 * P4 run 2: My offers, the company's offers (prototype ctOffersViewHTML, N4993–5010): a counter to
 * answer first (highlighted), then the newest; each row opens the deal room. The empty state as the
 * prototype's.
 */
const { t } = useI18n()
const company = useCompanyStore()
const offers = ref<OfferResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')

async function load(): Promise<void> {
  state.value = 'loading'
  const response = await v1ContentOffersIndex()
  if (response.status !== 200) {
    state.value = 'error'
    return
  }
  offers.value = response.data.data
  state.value = 'ready'
}
onMounted(load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void load()
  },
)
</script>

<template>
  <div class="my-offers" data-test="my-offers">
    <PmSkeleton v-if="state === 'loading'" :lines="3" />
    <PmNotice v-else-if="state === 'error'" tone="error" data-test="my-offers-error">{{
      t('content.deals.mine.loadFailed')
    }}</PmNotice>
    <PmEmptyState
      v-else-if="offers.length === 0"
      :icon="ArrowLeftRight"
      :title="t('content.deals.mine.emptyTitle')"
      :text="t('content.deals.mine.emptyText')"
      data-test="my-offers-empty"
    />
    <OfferList
      v-else
      :offers="offers"
      side="producer"
      :to="(o) => ({ name: 'content-offer', params: { offerId: o.id } })"
    />
  </div>
</template>
