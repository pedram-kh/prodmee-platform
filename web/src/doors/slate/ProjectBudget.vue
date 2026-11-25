<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { Plus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  BudgetCurrencyRequestCurrency,
  v1ProjectsBudgetCategoriesDestroy,
  v1ProjectsBudgetCategoriesStore,
  v1ProjectsBudgetCategoriesUpdate,
  v1ProjectsBudgetCurrency,
  v1ProjectsBudgetItemsDestroy,
  v1ProjectsBudgetItemsStore,
  v1ProjectsBudgetItemsUpdate,
  v1ProjectsBudgetShow,
  v1ProjectsBudgetStandard,
  type BudgetResource,
  type BudgetResourceCategoriesItem,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import {
  PmButton,
  PmField,
  PmInput,
  PmSelect,
  PmSkeleton,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { formatMinor, minorToInput, percent, toMinor } from './money'
import { onTabRefresh } from './tabRefresh'

/*
 * The budget plan (P2-05 B-S2; prototype budget tracker 3936–3975): spent against budget for the
 * plan and each department, the departments' lines, and the costs a linked department takes from its
 * pre-production list. The owner company's people edit (QB2 = B); partners read; externals never see
 * it (the page does not show the section). Amounts are typed as decimals and sent in minor units of
 * the plan's currency; the server sums them. Differs from the prototype: a line carries its budgeted
 * and its spent amount (the department's figures are its lines' sums), and any of the company's nine
 * currencies (QB10 = A).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()
const budget = ref<BudgetResource | null>(null)
const busy = ref(false)
const newCategory = ref('')
// One department's new-line form open at a time (a phone would otherwise show eleven).
const openFor = ref<string | null>(null)
const drafts = reactive<Record<string, { label: string; budget: string; spent: string }>>({})

const currencies = computed<SelectOption[]>(() =>
  Object.values(BudgetCurrencyRequestCurrency).map((c) => ({ value: c, label: c })),
)
const editing = computed(() => budget.value?.can.edit === true)

function money(minor: number): string {
  const b = budget.value
  return b?.currency ? formatMinor(minor, b.currency, b.exponent, locale.value) : String(minor)
}
function draft(id: string): { label: string; budget: string; spent: string } {
  drafts[id] ??= { label: '', budget: '', spent: '' }
  return drafts[id]
}

async function load(): Promise<void> {
  const response = await v1ProjectsBudgetShow(props.project.id)
  if (response.status === 200) budget.value = response.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

/** One write: the answer is the whole plan; a refused field is shown, anything else a toast. */
async function write(call: () => Promise<{ status: number; data: unknown }>): Promise<boolean> {
  busy.value = true
  fields.clear()
  const response = await call()
  busy.value = false
  if (response.status === 200) {
    budget.value = (response.data as { data: BudgetResource }).data
    return true
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
  return false
}

function amount(text: string): number | null {
  const minor = toMinor(text, budget.value?.exponent ?? 2)
  if (minor === null) toast.show(t('budget.invalidAmount'), 'error')
  return minor
}

const setCurrency = (currency: string) =>
  write(() =>
    v1ProjectsBudgetCurrency(props.project.id, {
      currency: currency as keyof typeof BudgetCurrencyRequestCurrency,
    }),
  )
const loadStandard = () => write(() => v1ProjectsBudgetStandard(props.project.id))

async function addCategory(): Promise<void> {
  if (!newCategory.value.trim()) return
  const name = newCategory.value
  if (await write(() => v1ProjectsBudgetCategoriesStore(props.project.id, { name })))
    newCategory.value = ''
}
async function renameCategory(category: BudgetResourceCategoriesItem, name: string): Promise<void> {
  if (!name.trim() || name.trim() === category.name) return
  await write(() => v1ProjectsBudgetCategoriesUpdate(props.project.id, category.id, { name }))
}
async function removeCategory(category: BudgetResourceCategoriesItem): Promise<void> {
  const ok = await confirm({
    title: t('budget.removeCategoryTitle', { name: category.name }),
    message: t('budget.removeCategoryText'),
    confirmLabel: t('budget.remove'),
    danger: true,
  })
  if (ok) await write(() => v1ProjectsBudgetCategoriesDestroy(props.project.id, category.id))
}

async function addItem(category: BudgetResourceCategoriesItem): Promise<void> {
  const d = draft(category.id)
  const budgetMinor = amount(d.budget)
  const spentMinor = amount(d.spent)
  if (budgetMinor === null || spentMinor === null || !d.label.trim()) return
  const done = await write(() =>
    v1ProjectsBudgetItemsStore(props.project.id, category.id, {
      label: d.label,
      budgetMinor,
      spentMinor,
    }),
  )
  if (done) {
    Object.assign(d, { label: '', budget: '', spent: '' })
    openFor.value = null
  }
}
async function updateItem(
  id: string,
  key: 'budgetMinor' | 'spentMinor',
  text: string,
): Promise<void> {
  const minor = amount(text)
  if (minor === null) return
  await write(() => v1ProjectsBudgetItemsUpdate(props.project.id, id, { [key]: minor }))
}
const removeItem = (id: string) => write(() => v1ProjectsBudgetItemsDestroy(props.project.id, id))

function left(c: { budgetMinor: number; spentMinor: number }): string {
  const rest = c.budgetMinor - c.spentMinor
  return rest >= 0
    ? t('budget.left', { amount: money(rest) })
    : t('budget.over', { amount: money(-rest) })
}
const value = (e: Event) => (e.target as HTMLInputElement).value
</script>

<template>
  <section class="depth budget" data-test="budget" :aria-busy="busy ? 'true' : undefined">
    <div class="depth__head">
      <h2 class="depth__title mono">{{ t('budget.title') }}</h2>
      <span v-if="budget" class="depth__figure mono" data-test="budget-total">
        {{
          t('budget.figure', {
            spent: money(budget.spentMinor),
            budget: money(budget.budgetMinor),
            percent: percent(budget.spentMinor, budget.budgetMinor),
          })
        }}
      </span>
    </div>
    <PmSkeleton v-if="!budget" :lines="2" />
    <template v-else>
      <div
        class="depth__bar"
        :class="{ 'depth__bar--over': budget.spentMinor > budget.budgetMinor }"
        aria-hidden="true"
      >
        <i
          :style="{ width: `${Math.min(100, percent(budget.spentMinor, budget.budgetMinor))}%` }"
        />
      </div>
      <p class="depth__hint">{{ t('budget.hint') }}</p>
      <div v-if="editing" class="depth__actions budget__tools">
        <PmField :label="t('budget.currency')" class="budget__currency">
          <PmSelect
            :model-value="budget.currency ?? ''"
            :options="currencies"
            size="sm"
            data-test="budget-currency"
            @update:model-value="setCurrency"
          />
        </PmField>
        <PmButton variant="ghost" size="sm" data-test="budget-standard" @click="loadStandard">{{
          t('budget.loadStandard')
        }}</PmButton>
      </div>
      <p v-if="budget.categories.length === 0" class="depth__empty" data-test="budget-empty">
        {{ editing ? t('budget.emptyEdit') : t('budget.empty') }}
      </p>
      <ul class="depth__list">
        <li
          v-for="category in budget.categories"
          :key="category.id"
          class="budget__cat"
          data-test="budget-category"
        >
          <div class="depth__head">
            <PmInput
              v-if="editing"
              class="budget__name"
              :model-value="category.name"
              :aria-label="t('budget.categoryName')"
              data-test="budget-category-name"
              @change="renameCategory(category, value($event))"
            />
            <h3 v-else class="depth__subtitle">{{ category.name }}</h3>
            <span class="depth__figure mono" data-test="budget-category-figure">
              {{ money(category.spentMinor) }} / {{ money(category.budgetMinor) }}
            </span>
            <PmButton
              v-if="editing"
              size="sm"
              variant="ghost"
              :icon="X"
              icon-only
              :label="t('budget.removeCategory', { name: category.name })"
              data-test="budget-category-remove"
              @click="removeCategory(category)"
            />
          </div>
          <div
            class="depth__bar"
            :class="{ 'depth__bar--over': category.spentMinor > category.budgetMinor }"
            aria-hidden="true"
          >
            <i
              :style="{
                width: `${Math.min(100, percent(category.spentMinor, category.budgetMinor))}%`,
              }"
            />
          </div>
          <p class="depth__meta">
            {{ t('budget.used', { percent: percent(category.spentMinor, category.budgetMinor) }) }}
            · {{ left(category) }}
          </p>
          <ul v-if="category.items.length" class="budget__items">
            <li
              v-for="item in category.items"
              :key="item.id"
              class="budget__item"
              data-test="budget-item"
            >
              <span class="budget__label">{{ item.label }}</span>
              <template v-if="editing">
                <PmInput
                  :model-value="minorToInput(item.budgetMinor, budget.exponent)"
                  inputmode="decimal"
                  :aria-label="t('budget.budgeted', { label: item.label })"
                  data-test="budget-item-budget"
                  @change="updateItem(item.id, 'budgetMinor', value($event))"
                />
                <PmInput
                  :model-value="minorToInput(item.spentMinor, budget.exponent)"
                  inputmode="decimal"
                  :aria-label="t('budget.spent', { label: item.label })"
                  data-test="budget-item-spent"
                  @change="updateItem(item.id, 'spentMinor', value($event))"
                />
                <PmButton
                  size="sm"
                  variant="ghost"
                  :icon="X"
                  icon-only
                  :label="t('budget.removeItem', { label: item.label })"
                  data-test="budget-item-remove"
                  @click="removeItem(item.id)"
                />
              </template>
              <span v-else class="mono budget__amounts">
                {{ money(item.spentMinor) }} / {{ money(item.budgetMinor) }}
              </span>
            </li>
          </ul>
          <p v-if="category.linkedList" class="depth__meta" data-test="budget-linked">
            {{
              t('budget.linked', {
                list: t(`prepro.lists.${category.linkedList}`),
                amount: money(category.linkedMinor ?? 0),
              })
            }}
          </p>
          <PmButton
            v-if="editing && openFor !== category.id"
            class="budget__open"
            size="sm"
            variant="ghost"
            :icon="Plus"
            data-test="budget-item-open"
            @click="openFor = category.id"
            >{{ t('budget.addItem') }}</PmButton
          >
          <form
            v-if="editing && openFor === category.id"
            class="depth__add"
            data-test="budget-item-form"
            @submit.prevent="addItem(category)"
          >
            <PmField :label="t('budget.itemLabel')">
              <PmInput
                v-model="draft(category.id).label"
                :placeholder="t('budget.itemHint')"
                data-test="budget-item-label"
              />
            </PmField>
            <PmField :label="t('budget.budgetedLabel')">
              <PmInput
                v-model="draft(category.id).budget"
                inputmode="decimal"
                data-test="budget-item-new-budget"
              />
            </PmField>
            <PmField :label="t('budget.spentLabel')">
              <PmInput
                v-model="draft(category.id).spent"
                inputmode="decimal"
                data-test="budget-item-new-spent"
              />
            </PmField>
            <PmButton type="submit" size="sm" :icon="Plus" data-test="budget-item-add">{{
              t('budget.addItem')
            }}</PmButton>
          </form>
        </li>
      </ul>
      <form
        v-if="editing"
        class="depth__add"
        data-test="budget-category-form"
        @submit.prevent="addCategory"
      >
        <PmField :label="t('budget.newCategory')" :error="fields.error('name')">
          <PmInput
            v-model="newCategory"
            :placeholder="t('budget.newCategoryHint')"
            data-test="budget-category-new"
          />
        </PmField>
        <PmButton type="submit" :icon="Plus" data-test="budget-category-add">{{
          t('budget.addCategory')
        }}</PmButton>
      </form>
    </template>
  </section>
</template>

<style src="./depth.css"></style>
<style scoped>
.budget__tools {
  align-items: end;
}
.budget__currency {
  width: var(--currency-w);
}
.budget__cat {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.budget__open {
  justify-self: start;
}
.budget__name {
  flex: 1;
  min-width: var(--depth-field-min);
}
.budget__items {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.budget__item {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--sp-3);
  font-size: var(--fs-sm);
}
.budget__item:has(.budget__amounts) {
  grid-template-columns: minmax(0, 1fr) auto;
}
.budget__label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.budget__amounts {
  color: var(--text2);
}
@media (max-width: 760px) {
  .budget__item {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
  }
  .budget__label {
    grid-column: 1 / -1;
  }
}
</style>
