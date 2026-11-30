<script setup lang="ts">
import { usd } from './usd'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ChevronLeft, ChevronRight } from '@lucide/vue'

import {
  UpdateCompanyRequestAiModel,
  v1CompanyShow,
  v1CompanySicalaKeyDestroy,
  v1CompanySicalaKeyShow,
  v1CompanySicalaKeyUpdate,
  v1CompanySicalaUsage,
  v1CompanySicalaUsageCalls,
  v1CompanyUpdate,
  type V1CompanySicalaKeyShow200Data,
  type V1CompanySicalaUsage200Data,
  type V1CompanySicalaUsageCalls200DataItem,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmCard,
  PmEmptyState,
  PmField,
  PmIcon,
  PmInput,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmSwitch,
  PmTable,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { relativeTime } from '@/shared/time'
import { useSicalaStore } from './sicalaStore'

/*
 * Settings → Sícala (P1-06, D9-D12; the prototype's Settings → API Key and Usage, 4171-4217): the
 * company's model and monthly budget and whether Sícala is on (owners and admins), the company's
 * own Anthropic key (owners only, write-only, last four), and a month of usage with the budget.
 * No "reset counters": usage is a billing record.
 */
const { t, locale } = useI18n()
const company = useCompanyStore()
const sicala = useSicalaStore()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()

const manages = computed(() => company.active?.role === 'owner' || company.active?.role === 'admin')
const isOwner = computed(() => company.active?.role === 'owner')
const loaded = ref(false)
const saving = ref(false)
const form = reactive({ model: '', cap: '', enabled: true })
const key = ref<V1CompanySicalaKeyShow200Data | null>(null)
const newKey = ref('')
const savingKey = ref(false)
const month = ref(new Date().toISOString().slice(0, 7))
const usage = ref<V1CompanySicalaUsage200Data | null>(null)
// Recent activity: one page at a time, newest first (Pedram's walk), like the activity page.
const calls = ref<V1CompanySicalaUsageCalls200DataItem[]>([])
const callsCursor = ref<string | null>(null)
const loadingCalls = ref(false)

const MODEL_LABELS: Record<string, string> = {
  'claude-sonnet-5-5': 'Claude Sonnet 5.5',
  'claude-opus-5-5': 'Claude Opus 5.5',
  'claude-haiku-5-5': 'Claude Haiku 5.5',
}
const models = computed<SelectOption[]>(() => [
  {
    value: '',
    label: t('sicalaSettings.defaultModel', { model: MODEL_LABELS['claude-sonnet-5-5'] }),
  },
  ...Object.values(UpdateCompanyRequestAiModel)
    .filter((m) => typeof m === 'string')
    .map((m) => ({ value: m, label: MODEL_LABELS[m] ?? m })),
])

// A Sícala call costs fractions of a cent: amounts under a cent show four decimals, not "$0.00".
const money = (micros: number) => usd(micros, locale.value)
/*
 * CH-007 F7 (Pedram 2026-11-30): a company sees Sícala's money amounts only when a platform admin
 * switched on `sicala.show_costs`. Otherwise the API sends none (the fields are absent): the usage
 * shows counts and percentages, each table's cost column is its share of the month, and the
 * budget setting is not shown (the API refuses it then).
 */
const costsShown = computed(() => usage.value?.capMicros !== undefined)
const capShown = ref(false)
const costLabel = computed(() =>
  costsShown.value ? t('sicalaSettings.usage.cost') : t('sicalaSettings.usage.share'),
)
const share = (percent: number) => t('sicalaSettings.usage.sharePercent', { percent })
const tokens = (n: number) => new Intl.NumberFormat(locale.value).format(n)
const isThisMonth = computed(() => month.value === new Date().toISOString().slice(0, 7))
const monthLabel = computed(() =>
  new Date(`${month.value}-01T00:00:00Z`).toLocaleDateString(locale.value, {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }),
)

async function load(): Promise<void> {
  if (!manages.value) return
  const [settings, keyRes] = await Promise.all([v1CompanyShow(), v1CompanySicalaKeyShow()])
  if (settings.status === 200) {
    form.model = settings.data.data.aiModel ?? ''
    const cap = settings.data.data.aiMonthlyCapUsd
    capShown.value = cap !== undefined
    form.cap = cap === null || cap === undefined ? '' : String(cap)
    form.enabled = settings.data.data.sicalaEnabled
  }
  if (keyRes.status === 200) key.value = keyRes.data.data
  await loadUsage()
  loaded.value = true
}

async function loadUsage(): Promise<void> {
  const [response] = await Promise.all([v1CompanySicalaUsage({ month: month.value }), loadCalls()])
  if (response.status === 200) usage.value = response.data.data
}

/** The month's calls: the first page, or the next one after the last loaded. */
async function loadCalls(more = false): Promise<void> {
  loadingCalls.value = true
  try {
    const response = await v1CompanySicalaUsageCalls({
      month: month.value,
      limit: 20,
      ...(more && callsCursor.value ? { cursor: callsCursor.value } : {}),
    })
    if (response.status !== 200) return
    calls.value = more ? [...calls.value, ...response.data.data] : response.data.data
    callsCursor.value = response.data.meta.nextCursor
  } finally {
    loadingCalls.value = false
  }
}

function shiftMonth(delta: number): void {
  const d = new Date(`${month.value}-01T00:00:00Z`)
  d.setUTCMonth(d.getUTCMonth() + delta)
  month.value = d.toISOString().slice(0, 7)
  void loadUsage()
}

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  try {
    const response = await v1CompanyUpdate({
      aiModel: (form.model || null) as UpdateCompanyRequestAiModel,
      ...(capShown.value
        ? { aiMonthlyCapUsd: String(form.cap).trim() === '' ? null : Number(form.cap) }
        : {}),
      sicalaEnabled: form.enabled,
    })
    if (response.status === 200) {
      toast.show(t('sicalaSettings.saved'), 'ok')
      void sicala.loadStatus()
      await loadUsage()
    } else fields.set(response.data)
  } finally {
    saving.value = false
  }
}

async function saveKey(): Promise<void> {
  savingKey.value = true
  fields.clear()
  try {
    const response = await v1CompanySicalaKeyUpdate({ key: newKey.value.trim() })
    if (response.status === 200) {
      newKey.value = ''
      key.value = {
        set: true,
        last4: response.data.data.last4,
        updatedAt: response.data.data.updatedAt,
      }
      toast.show(t('sicalaSettings.key.saved'), 'ok')
      void sicala.loadStatus()
    } else fields.set(response.data)
  } finally {
    savingKey.value = false
  }
}

async function removeKey(): Promise<void> {
  const ok = await confirm({
    title: t('sicalaSettings.key.removeConfirm'),
    message: t('sicalaSettings.key.removeBody'),
    confirmLabel: t('sicalaSettings.key.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1CompanySicalaKeyDestroy()
  if (response.status === 204) {
    key.value = { set: false, last4: null, updatedAt: null }
    toast.show(t('sicalaSettings.key.removed'), 'ok')
    void sicala.loadStatus()
  }
}

// On a direct page load the companies arrive after the page mounts: load once the role is known
// (the P1-05 activity-page lesson).
watch(
  manages,
  (allowed) => {
    if (allowed && !loaded.value) void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="sicala-settings">
    <PmPageHeader :title="t('sicalaSettings.title')" />
    <PmCard v-if="!manages" data-test="sicala-settings-forbidden">
      <PmEmptyState :title="t('errors.forbidden')" />
    </PmCard>
    <PmSkeleton v-else-if="!loaded" />
    <template v-else>
      <PmCard>
        <form class="sicala-settings__form" data-test="sicala-settings-form" @submit.prevent="save">
          <PmField
            :label="t('sicalaSettings.model')"
            :hint="t('sicalaSettings.modelHelp')"
            :error="fields.error('aiModel')"
          >
            <PmSelect v-model="form.model" :options="models" data-test="sicala-model" />
          </PmField>
          <PmField
            v-if="capShown"
            :label="t('sicalaSettings.cap')"
            :hint="t('sicalaSettings.capHelp')"
            :error="fields.error('aiMonthlyCapUsd')"
          >
            <PmInput v-model="form.cap" type="number" data-test="sicala-cap" />
          </PmField>
          <PmSwitch
            v-model="form.enabled"
            :label="t('sicalaSettings.enabled')"
            data-test="sicala-enabled"
          />
          <div class="sicala-settings__actions">
            <PmButton
              type="submit"
              variant="primary"
              :loading="saving"
              data-test="sicala-settings-save"
              >{{ t('sicalaSettings.save') }}</PmButton
            >
          </div>
        </form>
      </PmCard>

      <PmCard>
        <template #header>
          <h2 class="sicala-settings__section">{{ t('sicalaSettings.key.title') }}</h2>
        </template>
        <p class="sicala-settings__text" data-test="sicala-key-state">
          {{
            key?.set
              ? t('sicalaSettings.key.set', { last4: key.last4 })
              : t('sicalaSettings.key.none')
          }}
        </p>
        <form v-if="isOwner" class="sicala-settings__key" @submit.prevent="saveKey">
          <PmField :label="t('sicalaSettings.key.input')" :error="fields.error('key')">
            <PmInput v-model="newKey" type="text" autocomplete="off" data-test="sicala-key-input" />
          </PmField>
          <div class="sicala-settings__actions">
            <PmButton
              v-if="key?.set"
              variant="ghost"
              data-test="sicala-key-remove"
              @click="removeKey"
              >{{ t('sicalaSettings.key.remove') }}</PmButton
            >
            <PmButton
              type="submit"
              :loading="savingKey"
              :disabled="newKey.trim() === ''"
              data-test="sicala-key-save"
              >{{
                key?.set ? t('sicalaSettings.key.replace') : t('sicalaSettings.key.save')
              }}</PmButton
            >
          </div>
        </form>
        <p v-else class="sicala-settings__muted">{{ t('sicalaSettings.key.ownersOnly') }}</p>
      </PmCard>

      <PmCard v-if="usage" data-test="sicala-usage">
        <template #header>
          <div class="sicala-settings__usage-head">
            <h2 class="sicala-settings__section">{{ t('sicalaSettings.usage.title') }}</h2>
            <div class="sicala-settings__month">
              <button
                type="button"
                class="sicala-settings__nav"
                :aria-label="t('sicalaSettings.usage.previous')"
                data-test="sicala-month-prev"
                @click="shiftMonth(-1)"
              >
                <PmIcon :icon="ChevronLeft" />
              </button>
              <span data-test="sicala-month">{{ monthLabel }}</span>
              <button
                type="button"
                class="sicala-settings__nav"
                :aria-label="t('sicalaSettings.usage.next')"
                :disabled="isThisMonth"
                data-test="sicala-month-next"
                @click="shiftMonth(1)"
              >
                <PmIcon :icon="ChevronRight" />
              </button>
            </div>
          </div>
        </template>
        <div class="sicala-settings__budget">
          <span v-if="costsShown" data-test="sicala-budget"
            >{{ money(usage.spentMicros ?? 0) }} {{ t('sicalaSettings.usage.of') }}
            {{ money(usage.capMicros ?? 0) }}</span
          >
          <span v-else data-test="sicala-budget">{{
            t('sicalaSettings.usage.allowanceUsed', { percent: usage.percent })
          }}</span>
          <progress
            class="sicala-settings__bar"
            :class="{ 'sicala-settings__bar--warn': usage.percent >= 80 }"
            max="100"
            :value="Math.min(usage.percent, 100)"
            :aria-label="t('sicalaSettings.usage.title')"
            data-test="sicala-budget-bar"
          />
        </div>
        <dl class="sicala-settings__stats">
          <div>
            <dt>{{ t('sicalaSettings.usage.calls') }}</dt>
            <dd data-test="sicala-calls">{{ tokens(usage.totals.calls) }}</dd>
          </div>
          <div>
            <dt>{{ t('sicalaSettings.usage.input') }}</dt>
            <dd>
              {{
                tokens(
                  usage.totals.inputTokens +
                    usage.totals.cacheReadTokens +
                    usage.totals.cacheWriteTokens,
                )
              }}
            </dd>
          </div>
          <div>
            <dt>{{ t('sicalaSettings.usage.output') }}</dt>
            <dd>{{ tokens(usage.totals.outputTokens) }}</dd>
          </div>
          <div v-if="costsShown">
            <dt>{{ t('sicalaSettings.usage.cost') }}</dt>
            <dd>{{ money(usage.totals.costMicros ?? 0) }}</dd>
          </div>
          <div v-else>
            <dt>{{ t('sicalaSettings.usage.allowance') }}</dt>
            <dd data-test="sicala-allowance">{{ share(usage.percent) }}</dd>
          </div>
        </dl>
        <p v-if="usage.totals.calls === 0" class="sicala-settings__muted">
          {{ t('sicalaSettings.usage.empty') }}
        </p>
        <template v-else>
          <h3 class="sicala-settings__sub">{{ t('sicalaSettings.usage.byPerson') }}</h3>
          <PmTable
            :columns="[
              { key: 'name', label: t('sicalaSettings.usage.person') },
              { key: 'calls', label: t('sicalaSettings.usage.calls') },
              { key: 'cost', label: costLabel },
            ]"
            :rows="
              usage.byPerson.map((p, i) => ({
                id: String(i),
                name: p.name ?? t('sicalaSettings.usage.deleted'),
                calls: tokens(p.calls),
                cost: costsShown ? money(p.costMicros ?? 0) : share(p.sharePercent),
              }))
            "
            :row-key="(r) => String(r.id)"
            :caption="t('sicalaSettings.usage.byPerson')"
            data-test="sicala-by-person"
          />
          <h3 class="sicala-settings__sub">{{ t('sicalaSettings.usage.byFeature') }}</h3>
          <PmTable
            :columns="[
              { key: 'feature', label: t('sicalaSettings.usage.feature') },
              { key: 'calls', label: t('sicalaSettings.usage.calls') },
              { key: 'cost', label: costLabel },
            ]"
            :rows="
              usage.byFeature.map((f) => ({
                id: f.feature,
                feature: t(`sicalaSettings.usage.features.${f.feature}`),
                calls: tokens(f.calls),
                cost: costsShown ? money(f.costMicros ?? 0) : share(f.sharePercent),
              }))
            "
            :row-key="(r) => String(r.id)"
            :caption="t('sicalaSettings.usage.byFeature')"
          />
          <h3 class="sicala-settings__sub">{{ t('sicalaSettings.usage.byModel') }}</h3>
          <PmTable
            data-test="sicala-by-model"
            :columns="[
              { key: 'model', label: t('sicalaSettings.usage.model') },
              { key: 'calls', label: t('sicalaSettings.usage.calls') },
              { key: 'input', label: t('sicalaSettings.usage.input') },
              { key: 'output', label: t('sicalaSettings.usage.output') },
              { key: 'cacheRead', label: t('sicalaSettings.usage.cacheRead') },
              { key: 'cacheWrite', label: t('sicalaSettings.usage.cacheWrite') },
              { key: 'cost', label: costLabel },
            ]"
            :rows="
              usage.byModel.map((m) => ({
                id: m.model,
                model: MODEL_LABELS[m.model] ?? m.model,
                calls: tokens(m.calls),
                input: tokens(m.inputTokens),
                output: tokens(m.outputTokens),
                cacheRead: tokens(m.cacheReadTokens),
                cacheWrite: tokens(m.cacheWriteTokens),
                cost: costsShown ? money(m.costMicros ?? 0) : share(m.sharePercent),
              }))
            "
            :row-key="(r) => String(r.id)"
            :caption="t('sicalaSettings.usage.byModel')"
          />
          <h3 class="sicala-settings__sub">{{ t('sicalaSettings.usage.recent') }}</h3>
          <PmTable
            :columns="[
              { key: 'when', label: t('sicalaSettings.usage.when') },
              { key: 'feature', label: t('sicalaSettings.usage.feature') },
              { key: 'person', label: t('sicalaSettings.usage.person') },
              { key: 'model', label: t('sicalaSettings.usage.model') },
              ...(costsShown ? [{ key: 'cost', label: t('sicalaSettings.usage.cost') }] : []),
            ]"
            data-test="sicala-recent"
            :rows="
              calls.map((r, i) => ({
                id: String(i),
                when: relativeTime(r.createdAt, locale),
                feature: t(`sicalaSettings.usage.features.${r.feature}`),
                person: r.name ?? t('sicalaSettings.usage.deleted'),
                model: MODEL_LABELS[r.model] ?? r.model,
                cost: r.costMicros === undefined ? '' : money(r.costMicros),
              }))
            "
            :row-key="(r) => String(r.id)"
            :caption="t('sicalaSettings.usage.recent')"
          />
          <PmButton
            v-if="callsCursor"
            data-test="sicala-recent-more"
            :loading="loadingCalls"
            @click="loadCalls(true)"
            >{{ t('sicalaSettings.usage.loadMore') }}</PmButton
          >
        </template>
        <p v-if="costsShown" class="sicala-settings__note">{{ t('sicalaSettings.usage.note') }}</p>
      </PmCard>
    </template>
  </div>
</template>

<style scoped>
.sicala-settings {
  display: grid;
  gap: var(--sp-5);
}
.sicala-settings__form,
.sicala-settings__key {
  display: grid;
  gap: var(--sp-5);
}
.sicala-settings__actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--sp-3);
}
/* CH-001 final polish 9: the H4 title (15/20, 600, text-primary), no longer red capitals. */
.sicala-settings__section {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.sicala-settings__sub {
  margin: var(--sp-5) 0 var(--sp-3);
  color: var(--text2);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
.sicala-settings__text,
.sicala-settings__muted,
.sicala-settings__note {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.sicala-settings__note {
  margin-top: var(--sp-5);
  color: var(--text3);
  font-size: var(--fs-xs);
}
.sicala-settings__usage-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.sicala-settings__month {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  color: var(--text);
  font-size: var(--fs-sm);
}
.sicala-settings__nav {
  display: inline-flex;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.sicala-settings__nav:disabled {
  opacity: 0.4;
  cursor: default;
}
.sicala-settings__nav:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-settings__budget {
  display: grid;
  gap: var(--sp-2);
  margin-bottom: var(--sp-5);
  color: var(--text);
  font-size: var(--fs-sm);
}
.sicala-settings__bar {
  width: 100%;
  height: var(--progress-h);
  overflow: hidden;
  border: 0;
  border-radius: var(--r-pill);
  background: var(--card2);
  appearance: none;
}
.sicala-settings__bar::-webkit-progress-bar {
  background: var(--card2);
}
.sicala-settings__bar::-webkit-progress-value {
  background: var(--red);
}
.sicala-settings__bar::-moz-progress-bar {
  background: var(--red);
}
.sicala-settings__bar--warn::-webkit-progress-value {
  background: var(--warn);
}
.sicala-settings__bar--warn::-moz-progress-bar {
  background: var(--warn);
}
.sicala-settings__stats {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--sp-4);
  margin: 0;
}
.sicala-settings__stats dt {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.sicala-settings__stats dd {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
}
@media (max-width: 760px) {
  .sicala-settings__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
