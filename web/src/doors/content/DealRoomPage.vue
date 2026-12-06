<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { ChevronLeft, FolderOpen, MessageSquareReply } from '@lucide/vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1ContentOffersRevise,
  v1ContentOffersShow,
  v1ContentOffersWithdraw,
  type OfferResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmEmptyState,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { useCompanyStore } from '@/shared/company/companyStore'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import AnswerForm from './AnswerForm.vue'
import DealSummary from './DealSummary.vue'
import DealThread from './DealThread.vue'
import LockNote from './LockNote.vue'
import { useContentCountsStore } from './contentCountsStore'
import { isOpen, lastTerms, producerPill, threadOf, useDealLabels, type Term } from './deals'

/*
 * P4 run 2: the deal room, the company's side (prototype ctOfferRoom, N5011–5059), as a page like
 * a project's: the deal's header, the conversation, the exclusive lock, the paused, accepted and
 * closed banners. Owners and admins withdraw an open or paused offer (confirmed) and answer a
 * counter with a revised offer; members read only. An accepted deal opens its Slate project.
 */
const route = useRoute()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()
const counts = useContentCountsStore()
const labels = useDealLabels()
const isPhone = useIsPhone()

const offer = ref<OfferResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'refused' | 'error'>('loading')
const id = computed(() => String(route.params.offerId ?? ''))
const revising = ref(false)
const busy = ref(false)
const refusal = ref<string | null>(null)

async function load(): Promise<void> {
  if (offer.value === null) state.value = 'loading'
  const response = await v1ContentOffersShow(id.value)
  if (response.status === 200) {
    offer.value = response.data.data
    state.value = 'ready'
    return
  }
  offer.value = null
  const status = response.status
  state.value = status === 404 ? 'missing' : status === 403 ? 'refused' : 'error'
}
onMounted(load)
watch(id, () => {
  offer.value = null
  revising.value = false
  void load()
})
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void load()
  },
)

const back = computed(() => ({
  label: t('content.deals.room.backToOffers'),
  to: { name: 'content', query: { tab: 'offers' } },
}))
const messages = computed(() => (offer.value ? threadOf(offer.value) : []))
/** Owners and admins act on the company's offers (P7); members read only. */
const canAct = computed(() => company.active?.role === 'owner' || company.active?.role === 'admin')
const canWithdraw = computed(
  () =>
    canAct.value &&
    offer.value !== null &&
    (isOpen(offer.value) || offer.value.status === 'frozen'),
)
const canRespond = computed(() => canAct.value && offer.value?.yourTurn === true)
const suggested = computed<Term[]>(() => (offer.value ? lastTerms(offer.value) : []))

function failure(status: number, data: unknown): string {
  const code = errorCode(data)
  if (status === 429) return t('errors.rateLimited')
  if (code === 'offer_not_open') return t('content.errors.offer_not_open')
  if (status === 403) return t('content.errors.not_owner_or_admin')
  return t('errors.generic')
}

async function revise(answer: { terms: Term[]; note: string | null }): Promise<void> {
  if (!offer.value) return
  busy.value = true
  refusal.value = null
  const response = await v1ContentOffersRevise(offer.value.id, answer)
  busy.value = false
  if (response.status === 200) {
    revising.value = false
    toast.show(t('content.deals.room.revisedSent'), 'ok')
    void counts.refreshCompany()
    await load()
    return
  }
  refusal.value = failure(response.status, response.data)
}

async function withdraw(): Promise<void> {
  if (!offer.value) return
  const ok = await confirm({
    title: t('content.deals.room.withdrawTitle'),
    message: t('content.deals.room.withdrawText'),
    confirmLabel: t('content.deals.room.withdraw'),
    danger: true,
  })
  if (!ok) return
  busy.value = true
  const response = await v1ContentOffersWithdraw(offer.value.id)
  busy.value = false
  if (response.status === 200) {
    toast.show(t('content.deals.room.withdrawn'), 'ok')
    void counts.refreshCompany()
  } else toast.show(failure(response.status, response.data), 'error')
  await load()
}
</script>

<template>
  <div class="room">
    <PmPageHeader :title="offer?.storyTitle ?? t('content.deals.room.title')">
      <template v-if="offer" #badge>
        <PmBadge :status="producerPill(offer)" data-test="deal-pill" />
      </template>
      <template #actions>
        <PmButton
          :icon="ChevronLeft"
          :to="back.to"
          :icon-only="isPhone"
          :label="isPhone ? back.label : undefined"
          data-test="deal-back"
          >{{ isPhone ? '' : back.label }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('content.deals.room.notFound')"
      data-test="deal-missing"
    >
      <PmButton :to="back.to">{{ back.label }}</PmButton>
    </PmEmptyState>
    <PmEmptyState
      v-else-if="state === 'refused'"
      :title="t('content.discover.refused')"
      data-test="deal-refused"
    />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.deals.room.loadFailed')
    }}</PmNotice>
    <template v-else-if="offer">
      <DealSummary :offer="offer" />
      <PmNotice v-if="offer.status === 'accepted'" tone="ok" data-test="deal-accepted">{{
        t('content.deals.room.acceptedProducer', { title: offer.storyTitle })
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'frozen'" tone="warn" data-test="deal-paused">{{
        t(`content.deals.room.pausedProducer.${offer.frozenReason ?? 'optioned'}`)
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'withdrawn'" data-test="deal-closed">{{
        t('content.deals.room.withdrawnProducer')
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'declined'" data-test="deal-closed">{{
        t('content.deals.room.declinedProducer')
      }}</PmNotice>
      <LockNote v-if="offer.exclusive && isOpen(offer)" data-test="deal-exclusive">{{
        t('content.deals.room.exclusiveProducer', {
          company: offer.companyName,
          months: t('content.deals.room.months', { count: offer.termMonths }, offer.termMonths),
        })
      }}</LockNote>
      <PmNotice v-if="!canAct && isOpen(offer)" data-test="deal-members-read">{{
        t('content.deals.room.membersRead')
      }}</PmNotice>
      <PmCard>
        <section class="room__conversation">
          <h2 class="room__label">
            {{ t('content.deals.room.conversation') }} · {{ labels.dealType(offer.dealType) }}
          </h2>
          <DealThread :messages="messages" mine="producer" />
        </section>
      </PmCard>
      <div
        v-if="
          canWithdraw ||
          (canRespond && !revising) ||
          (offer.status === 'accepted' && offer.projectId)
        "
        class="room__actions"
        data-test="deal-actions"
      >
        <PmButton
          v-if="canWithdraw"
          :loading="busy && !revising"
          data-test="deal-withdraw"
          @click="withdraw"
          >{{ t('content.deals.room.withdraw') }}</PmButton
        >
        <span class="room__spacer" />
        <PmButton
          v-if="offer.status === 'accepted' && offer.projectId"
          variant="primary"
          :icon="FolderOpen"
          :to="{ name: 'project', params: { projectId: offer.projectId } }"
          data-test="deal-open-project"
          >{{ t('content.deals.room.openProject') }}</PmButton
        >
        <PmButton
          v-if="canRespond && !revising"
          variant="primary"
          :icon="MessageSquareReply"
          data-test="deal-respond"
          @click="revising = true"
          >{{ t('content.deals.room.respond') }}</PmButton
        >
      </div>
      <AnswerForm
        v-if="revising && canRespond"
        :title="t('content.deals.room.revisedTitle')"
        :placeholder="t('content.deals.room.revisePlaceholder')"
        :send-label="t('content.deals.room.sendRevised')"
        :suggested="suggested"
        :busy="busy"
        :refusal="refusal"
        @send="revise"
        @cancel="revising = false"
      />
    </template>
  </div>
</template>

<style scoped>
.room {
  display: grid;
  gap: var(--sp-5);
}
.room__conversation {
  display: grid;
  gap: var(--sp-4);
}
.room__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.room__spacer {
  flex: 1;
}
.room__label {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
</style>
