<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { v1ContentStoriesOffers } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmButton,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSelect,
  PmTextarea,
  useToast,
} from '@/shared/design-system'
import TermsEditor from './TermsEditor.vue'
import {
  DEAL_TYPES,
  MONTHS_MAX,
  MONTHS_MIN,
  NOTE_MAX,
  filledTerms,
  incompleteTerms,
  useDealLabels,
  type DealType,
  type Term,
} from './deals'

/*
 * P4 run 2: Make an offer (prototype openMakeOffer, N4946–4990): the six deal-type cards with their
 * descriptions, Exclusive (yes by default), the window in months (1–36, 12 by default), the terms
 * (at least one), a message to the writer and the banner. Sent in the company's name; on success
 * the deal room opens. Full screen on a phone, as every dialog.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ storyId: string; title: string; penName: string; company: string }>()
const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const labels = useDealLabels()

const dealType = ref<DealType>('option')
const exclusive = ref('yes')
const months = ref('12')
const terms = ref<Term[]>([])
const note = ref('')
const tried = ref(false)
const busy = ref(false)
const refusal = ref<string | null>(null)

function reset(): void {
  dealType.value = 'option'
  exclusive.value = 'yes'
  months.value = '12'
  terms.value = [
    { label: '', value: '' },
    { label: '', value: '' },
  ]
  note.value = ''
  tried.value = false
  refusal.value = null
}
watch(open, (now) => {
  if (now) reset()
})

const monthsValue = computed(() => Number(months.value))
const monthsError = computed(() =>
  tried.value &&
  !(
    Number.isInteger(monthsValue.value) &&
    monthsValue.value >= MONTHS_MIN &&
    monthsValue.value <= MONTHS_MAX
  )
    ? t('content.deals.make.monthsRange')
    : undefined,
)
const termsError = computed(() => {
  if (!tried.value) return undefined
  if (incompleteTerms(terms.value)) return t('content.deals.terms.incomplete')
  if (filledTerms(terms.value).length === 0) return t('content.deals.terms.needOne')
  return undefined
})
const exclusiveOptions = computed(() => [
  { value: 'yes', label: t('content.deals.make.exclusiveYes') },
  { value: 'no', label: t('content.deals.make.exclusiveNo') },
])

async function send(): Promise<void> {
  tried.value = true
  refusal.value = null
  if (monthsError.value || termsError.value) return
  busy.value = true
  const response = await v1ContentStoriesOffers(props.storyId, {
    dealType: dealType.value,
    exclusive: exclusive.value === 'yes',
    termMonths: monthsValue.value,
    terms: filledTerms(terms.value),
    note: note.value.trim() || null,
  })
  busy.value = false
  if (response.status === 201) {
    open.value = false
    toast.show(t('content.deals.make.sent', { name: props.penName }), 'ok')
    void router.push({ name: 'content-offer', params: { offerId: response.data.data.id } })
    return
  }
  const code = errorCode(response.data)
  refusal.value =
    response.status === 429
      ? t('errors.rateLimited')
      : code === 'offer_exists' || code === 'story_not_available' || code === 'own_story'
        ? t(`content.errors.${code}`)
        : response.status === 403
          ? t('content.errors.not_owner_or_admin')
          : t('errors.generic')
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('content.deals.make.title', { title })"
    :description="t('content.deals.make.description', { company })"
    size="lg"
  >
    <form class="offer" data-test="offer-form" novalidate @submit.prevent="send">
      <fieldset class="offer__types">
        <legend class="offer__label">{{ t('content.deals.make.dealType') }}</legend>
        <label
          v-for="type in DEAL_TYPES"
          :key="type"
          class="offer__type"
          :class="{ 'offer__type--on': dealType === type }"
          :data-test="`deal-type-${type}`"
        >
          <input
            v-model="dealType"
            type="radio"
            name="deal-type"
            :value="type"
            class="offer__radio visually-hidden"
          />
          <span class="offer__type-name">{{ labels.dealType(type) }}</span>
          <span class="offer__type-desc">{{ labels.dealTypeDescription(type) }}</span>
        </label>
      </fieldset>
      <div class="offer__row">
        <PmField :label="t('content.deals.make.exclusive')">
          <PmSelect v-model="exclusive" :options="exclusiveOptions" data-test="offer-exclusive" />
        </PmField>
        <PmField
          :label="t('content.deals.make.months')"
          :hint="t('content.deals.make.monthsHint')"
          :error="monthsError"
        >
          <PmInput
            v-model="months"
            type="number"
            :min="MONTHS_MIN"
            :max="MONTHS_MAX"
            inputmode="numeric"
            data-test="offer-months"
          />
        </PmField>
      </div>
      <fieldset class="offer__terms">
        <legend class="offer__label">{{ t('content.deals.terms.title') }}</legend>
        <TermsEditor
          v-model="terms"
          :invalid="Boolean(termsError)"
          :described-by="termsError ? 'offer-terms-error' : undefined"
        />
        <p
          v-if="termsError"
          id="offer-terms-error"
          class="offer__error"
          role="alert"
          data-test="offer-terms-error"
        >
          {{ termsError }}
        </p>
      </fieldset>
      <PmField :label="t('content.deals.make.message')">
        <PmTextarea
          v-model="note"
          :rows="3"
          :maxlength="NOTE_MAX"
          :placeholder="t('content.deals.make.messagePlaceholder')"
          data-test="offer-note"
        />
      </PmField>
      <PmNotice>{{ t('content.deals.make.banner') }}</PmNotice>
      <PmNotice v-if="refusal" tone="error" data-test="offer-refusal">{{ refusal }}</PmNotice>
    </form>
    <template #footer>
      <PmButton data-test="offer-cancel" @click="open = false">{{
        t('content.deals.make.cancel')
      }}</PmButton>
      <PmButton variant="primary" :loading="busy" data-test="offer-send" @click="send">{{
        t('content.deals.make.send')
      }}</PmButton>
    </template>
  </PmDialog>
</template>

<style scoped>
.offer {
  display: grid;
  gap: var(--sp-5);
}
.offer__types,
.offer__terms {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}
.offer__types {
  grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));
}
.offer__label {
  margin-bottom: var(--sp-2);
  padding: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.offer__type {
  position: relative;
  display: grid;
  gap: var(--sp-1);
  align-content: start;
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: var(--card2);
  cursor: pointer;
  transition: border-color var(--t-fast);
}
.offer__type:hover {
  border-color: var(--text3);
}
.offer__type--on,
.offer__type--on:hover {
  border-color: var(--red);
  background: var(--red-glow2);
}
.offer__type:has(.offer__radio:focus-visible) {
  box-shadow: var(--focus-ring);
}
.offer__type-name {
  font-size: var(--fs-sm);
  font-weight: var(--fw-bold);
}
.offer__type-desc {
  color: var(--text2);
  font-size: var(--fs-xs);
  line-height: var(--lh-body);
}
/*
 * P4 run 3 (V2, the run 2 walk): Exclusive and Window (months) on one line on desktop, labels and
 * controls at the same height, the window's hint under its control pushing neither (each field keeps
 * its own height: `align-items: start`); stacked on a phone.
 */
.offer__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  align-items: start;
  gap: var(--sp-4);
}
@media (max-width: 760px) {
  .offer__row {
    grid-template-columns: minmax(0, 1fr);
  }
}
.offer__error {
  margin: 0;
  color: var(--danger-text);
  font-size: var(--fs-sm);
}
</style>
