<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Check, ChevronLeft, MessageSquareReply } from '@lucide/vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  v1MeOffersAccept,
  v1MeOffersCounter,
  v1MeOffersDecline,
  v1MeOffersShow,
  type OfferResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmDialog,
  PmEmptyState,
  PmField,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  PmTextarea,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import AnswerForm from './AnswerForm.vue'
import DealSummary from './DealSummary.vue'
import DealThread from './DealThread.vue'
import LockNote from './LockNote.vue'
import { useContentCountsStore } from './contentCountsStore'
import {
  NOTE_MAX,
  isOpen,
  lastTerms,
  threadOf,
  useDealLabels,
  writerPill,
  type Term,
} from './deals'

/*
 * P4 run 2: the offer room, the writer's side (prototype wOfferRoom, N5242–5290): the deal's
 * header, the conversation, the exclusive banner and the accept banner. When it is the writer's
 * turn: Decline (confirmed, an optional note), Counter (terms and a message) and Accept (confirmed;
 * the deal starts and the story moves into the producer's slate). A paused or closed offer has no
 * buttons, only its banner.
 */
const route = useRoute()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const counts = useContentCountsStore()
const labels = useDealLabels()
const isPhone = useIsPhone()

const offer = ref<OfferResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
const id = computed(() => String(route.params.offerId ?? ''))
const countering = ref(false)
const declining = ref(false)
const declineNote = ref('')
const busy = ref(false)
const refusal = ref<string | null>(null)

/*
 * P4 run 3: Sícala opens an offer with the counter form filled (`counter=1`, a note and one term in
 * the query). The writer reviews and sends it; nothing is sent from here. Read once per offer.
 */
const prefillTaken = ref(false)
function text(value: unknown): string | undefined {
  return typeof value === 'string' && value.trim() !== '' ? value.trim() : undefined
}
const prefill = computed(() => {
  const note = text(route.query.note)
  const label = text(route.query.termLabel)
  const value = text(route.query.termValue)
  return { note, term: label && value ? { label, value } : undefined }
})
function takePrefill(): void {
  if (prefillTaken.value || route.query.counter !== '1' || !yourTurn.value) return
  prefillTaken.value = true
  countering.value = true
}

async function load(): Promise<void> {
  if (offer.value === null) state.value = 'loading'
  const response = await v1MeOffersShow(id.value)
  if (response.status === 200) {
    offer.value = response.data.data
    state.value = 'ready'
    takePrefill()
    return
  }
  offer.value = null
  state.value = response.status === 404 ? 'missing' : 'error'
}
onMounted(load)
watch(id, () => {
  offer.value = null
  countering.value = false
  prefillTaken.value = false
  void load()
})

const back = computed(() => ({
  label: t('content.deals.room.backToWriterOffers'),
  to: { name: 'write-offers' },
}))
const messages = computed(() => (offer.value ? threadOf(offer.value) : []))
const yourTurn = computed(() => offer.value?.yourTurn === true)
const suggested = computed<Term[]>(() => (offer.value ? lastTerms(offer.value) : []))
const months = computed(() =>
  offer.value
    ? t('content.deals.room.months', { count: offer.value.termMonths }, offer.value.termMonths)
    : '',
)

function failure(status: number, data: unknown): string {
  const code = errorCode(data)
  if (status === 429) return t('errors.rateLimited')
  if (code === 'offer_not_open' || code === 'story_not_available')
    return t(`content.errors.${code}`)
  return t('errors.generic')
}

async function done(message: string): Promise<void> {
  toast.show(message, 'ok')
  void counts.refreshWriter()
  await load()
}

async function counter(answer: { terms: Term[]; note: string | null }): Promise<void> {
  if (!offer.value) return
  busy.value = true
  refusal.value = null
  const response = await v1MeOffersCounter(offer.value.id, answer)
  busy.value = false
  if (response.status === 200) {
    countering.value = false
    await done(t('content.deals.room.counterSent', { company: offer.value.companyName }))
    return
  }
  refusal.value = failure(response.status, response.data)
}

async function accept(): Promise<void> {
  if (!offer.value) return
  const o = offer.value
  const ok = await confirm({
    title: t('content.deals.room.acceptTitle'),
    message: [
      t('content.deals.room.acceptText', { company: o.companyName, title: o.storyTitle }),
      o.exclusive ? t('content.deals.room.acceptExclusive', { months: months.value }) : '',
    ]
      .filter(Boolean)
      .join(' '),
    confirmLabel: t('content.deals.room.accept'),
  })
  if (!ok) return
  busy.value = true
  refusal.value = null
  const response = await v1MeOffersAccept(o.id, {})
  busy.value = false
  if (response.status === 200) {
    countering.value = false
    await done(t('content.deals.room.accepted', { title: o.storyTitle, company: o.companyName }))
    return
  }
  refusal.value = failure(response.status, response.data)
  await load()
}

function openDecline(): void {
  declineNote.value = ''
  declining.value = true
}
async function decline(): Promise<void> {
  if (!offer.value) return
  busy.value = true
  refusal.value = null
  const note = declineNote.value.trim()
  const response = await v1MeOffersDecline(offer.value.id, note ? { note } : {})
  busy.value = false
  declining.value = false
  if (response.status === 200) {
    countering.value = false
    await done(t('content.deals.room.declined'))
    return
  }
  refusal.value = failure(response.status, response.data)
  await load()
}
</script>

<template>
  <div class="oroom">
    <PmPageHeader :title="offer?.storyTitle ?? t('content.deals.room.title')">
      <template v-if="offer" #badge>
        <PmBadge :status="writerPill(offer)" data-test="offer-pill" />
      </template>
      <template #actions>
        <PmButton
          :icon="ChevronLeft"
          :to="back.to"
          :icon-only="isPhone"
          :label="isPhone ? back.label : undefined"
          data-test="offer-back"
          >{{ isPhone ? '' : back.label }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :title="t('content.deals.room.notFound')"
      data-test="offer-missing"
    >
      <PmButton :to="back.to">{{ back.label }}</PmButton>
    </PmEmptyState>
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.deals.room.loadFailed')
    }}</PmNotice>
    <template v-else-if="offer">
      <DealSummary :offer="offer" />
      <PmNotice v-if="offer.status === 'accepted'" tone="ok" data-test="offer-accepted">{{
        t('content.deals.room.acceptedWriter', { company: offer.companyName })
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'frozen'" tone="warn" data-test="offer-paused">{{
        t(`content.deals.room.pausedWriter.${offer.frozenReason ?? 'optioned'}`)
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'withdrawn'" data-test="offer-closed">{{
        t('content.deals.room.withdrawnWriter', { company: offer.companyName })
      }}</PmNotice>
      <PmNotice v-else-if="offer.status === 'declined'" data-test="offer-closed">{{
        t('content.deals.room.declinedWriter')
      }}</PmNotice>
      <PmCard>
        <section class="oroom__conversation">
          <h2 class="oroom__label">
            {{ t('content.deals.room.conversation') }} · {{ labels.dealType(offer.dealType) }}
          </h2>
          <DealThread :messages="messages" mine="writer" />
        </section>
      </PmCard>
      <LockNote v-if="offer.exclusive && isOpen(offer)" data-test="offer-exclusive">{{
        t('content.deals.room.exclusiveWriter', { company: offer.companyName, months })
      }}</LockNote>
      <PmNotice v-if="yourTurn" data-test="offer-accept-banner">{{
        t('content.deals.room.acceptBanner')
      }}</PmNotice>
      <PmNotice v-if="refusal && !countering" tone="error" data-test="offer-refusal">{{
        refusal
      }}</PmNotice>
      <AnswerForm
        v-if="countering && yourTurn"
        :title="t('content.deals.room.counterTitle')"
        :placeholder="t('content.deals.room.counterPlaceholder')"
        :send-label="t('content.deals.room.sendCounter')"
        :suggested="suggested"
        :busy="busy"
        :refusal="refusal"
        :prefill="route.query.counter === '1' ? prefill : null"
        @send="counter"
        @cancel="countering = false"
      />
      <div v-else-if="yourTurn" class="oroom__actions" data-test="offer-actions">
        <PmButton :disabled="busy" data-test="offer-decline" @click="openDecline">{{
          t('content.deals.room.decline')
        }}</PmButton>
        <span class="oroom__spacer" />
        <PmButton
          :icon="MessageSquareReply"
          :disabled="busy"
          data-test="offer-counter"
          @click="countering = true"
          >{{ t('content.deals.room.counter') }}</PmButton
        >
        <PmButton
          variant="success"
          :icon="Check"
          :loading="busy"
          data-test="offer-accept"
          @click="accept"
          >{{ t('content.deals.room.accept') }}</PmButton
        >
      </div>
      <PmDialog
        v-model:open="declining"
        :title="t('content.deals.room.declineTitle')"
        :description="t('content.deals.room.declineText', { company: offer.companyName })"
        size="sm"
      >
        <PmField :label="t('content.deals.room.declineNote')">
          <PmTextarea
            v-model="declineNote"
            :rows="3"
            :maxlength="NOTE_MAX"
            data-test="offer-decline-note"
          />
        </PmField>
        <template #footer>
          <PmButton data-test="offer-decline-cancel" @click="declining = false">{{
            t('content.deals.room.cancel')
          }}</PmButton>
          <PmButton
            variant="danger"
            :loading="busy"
            data-test="offer-decline-confirm"
            @click="decline"
            >{{ t('content.deals.room.decline') }}</PmButton
          >
        </template>
      </PmDialog>
    </template>
  </div>
</template>

<style scoped>
.oroom {
  display: grid;
  gap: var(--sp-5);
}
.oroom__conversation {
  display: grid;
  gap: var(--sp-4);
}
.oroom__label {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.oroom__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.oroom__spacer {
  flex: 1;
}
</style>
