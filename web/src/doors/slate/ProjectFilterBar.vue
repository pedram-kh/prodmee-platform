<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Search, Users } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsPeople, type ProjectPersonResource } from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmAvatar,
  PmButton,
  PmCheckbox,
  PmIcon,
  PmInput,
  PmPopover,
  PmSelect,
  type SelectOption,
} from '@/shared/design-system'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'
import type { ProjectFilters } from './useProjectFilters'

/*
 * The filter bar of the board and the list (prototype filterBar, 2376-2401): search, format,
 * genre, origin, budget, people, Clear, "N shown". The list adds stage and "Archived". People
 * (prototype peopleFilterHTML, 2404-2443; P2-02 D12, P9 = A): everyone on the projects you can see;
 * a project must have every person ticked (AND). An external has no origin or budget filter (D5).
 * The co-production filter waits for half 2. Format and genre list the built-in
 * items, then the company's own (C7). Search waits 300 ms after typing. Walk F3: every control has
 * one height (the inputs' --control-h) and each select is as wide as its content.
 */
const props = defineProps<{
  filters: ProjectFilters
  shown: number
  withStage?: boolean
  external?: boolean
}>()
const emit = defineEmits<{ change: [patch: Partial<ProjectFilters>]; clear: [] }>()
const { t } = useI18n()
const slate = useSlateStore()
const labels = useSlateLabels()
const company = useCompanyStore()

const people = ref<ProjectPersonResource[]>([])
async function loadPeople(): Promise<void> {
  const id = company.activeId
  if (!id) return
  const response = await v1ProjectsPeople()
  if (company.activeId === id && response.status === 200) people.value = response.data.data
}
onMounted(loadPeople)
watch(() => company.activeId, loadPeople)
const picked = computed(() => new Set(props.filters.people))
function togglePerson(id: string, on: boolean): void {
  const next = props.filters.people.filter((p) => p !== id)
  emit('change', { people: on ? [...next, id] : next })
}

const q = ref(props.filters.q)
watch(
  () => props.filters.q,
  (value) => {
    if (value !== q.value.trim()) q.value = value
  },
)
let timer: ReturnType<typeof setTimeout> | undefined
watch(q, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => emit('change', { q: value.trim() }), 300)
})

const all = (label: string): SelectOption => ({ value: '', label })
const formats = computed<SelectOption[]>(() => [
  all(t('slate.filters.allFormats')),
  ...(slate.meta?.formats ?? []).map((code) => ({ value: code, label: t(`slate.format.${code}`) })),
  ...slate.formats.map((o) => ({ value: o.id, label: o.name })),
])
const genres = computed<SelectOption[]>(() => [
  all(t('slate.filters.allGenres')),
  ...(slate.meta?.genres ?? []).map((code) => ({ value: code, label: t(`slate.genre.${code}`) })),
  ...slate.genres.map((o) => ({ value: o.id, label: o.name })),
])
const origins = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyOrigin')),
  // Short labels here (walk F3): the form's long ones made this select the widest.
  ...['internal', 'external'].map((code) => ({
    value: code,
    label: t(`slate.filters.origins.${code}`),
  })),
])
const budgets = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyBudget')),
  ...(slate.meta?.budgetTiers ?? []).map((code) => ({ value: code, label: labels.budget(code) })),
])
const coprods = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyCoprod')),
  { value: 'yes', label: t('slate.filters.coprodYes') },
  { value: 'no', label: t('slate.filters.coprodNo') },
])
const stages = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyStage')),
  ...(slate.meta?.stages ?? []).map((code) => ({ value: code, label: labels.stage(code) })),
])

function choose(key: keyof ProjectFilters, value: string | boolean): void {
  emit('change', { [key]: value })
}
</script>

<template>
  <div class="filters" role="search" data-test="project-filters">
    <label class="filters__search">
      <span class="visually-hidden">{{ t('slate.filters.search') }}</span>
      <PmIcon :icon="Search" size="sm" />
      <PmInput
        v-model="q"
        type="search"
        :placeholder="t('slate.filters.search')"
        data-test="filter-search"
      />
    </label>
    <label class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.format') }}</span>
      <PmSelect
        :model-value="filters.format"
        :options="formats"
        data-test="filter-format"
        @update:model-value="choose('format', $event)"
      />
    </label>
    <label class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.genre') }}</span>
      <PmSelect
        :model-value="filters.genre"
        :options="genres"
        data-test="filter-genre"
        @update:model-value="choose('genre', $event)"
      />
    </label>
    <label v-if="!external" class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.origin') }}</span>
      <PmSelect
        :model-value="filters.origin"
        :options="origins"
        data-test="filter-origin"
        @update:model-value="choose('origin', $event)"
      />
    </label>
    <label v-if="!external" class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.budget') }}</span>
      <PmSelect
        :model-value="filters.budget"
        :options="budgets"
        data-test="filter-budget"
        @update:model-value="choose('budget', $event)"
      />
    </label>
    <label class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.coprod') }}</span>
      <PmSelect
        :model-value="filters.coprod"
        :options="coprods"
        data-test="filter-coprod"
        @update:model-value="choose('coprod', $event)"
      />
    </label>
    <PmPopover :label="t('slate.filters.people')">
      <template #trigger>
        <PmButton :icon="Users" data-test="filter-people">{{
          filters.people.length
            ? t('slate.filters.peopleCount', { count: filters.people.length })
            : t('slate.filters.people')
        }}</PmButton>
      </template>
      <div class="filters__people" data-test="filter-people-list">
        <p class="filters__peopleTitle mono">{{ t('slate.filters.peopleHint') }}</p>
        <p v-if="people.length === 0" class="filters__none">{{ t('slate.filters.noPeople') }}</p>
        <div
          v-for="p in people"
          :key="p.id"
          class="filters__person"
          :data-test="`filter-person-${p.id}`"
        >
          <PmAvatar
            :name="p.name"
            :src="p.photo?.sm ?? null"
            :tone="p.external ? 'external' : 'internal'"
            size="sm"
          />
          <PmCheckbox
            :model-value="picked.has(p.id)"
            :label="p.external ? `${p.name} · ${t('slate.people.external')}` : p.name"
            @update:model-value="togglePerson(p.id, Boolean($event))"
          />
        </div>
      </div>
    </PmPopover>
    <label v-if="withStage" class="filters__item">
      <span class="visually-hidden">{{ t('slate.filters.stage') }}</span>
      <PmSelect
        :model-value="filters.stage"
        :options="stages"
        data-test="filter-stage"
        @update:model-value="choose('stage', $event)"
      />
    </label>
    <PmCheckbox
      v-if="withStage"
      :model-value="filters.archived"
      :label="t('slate.filters.archived')"
      data-test="filter-archived"
      @update:model-value="choose('archived', $event)"
    />
    <PmButton variant="ghost" data-test="filter-clear" @click="emit('clear')">{{
      t('slate.filters.clear')
    }}</PmButton>
    <span class="filters__shown mono" data-test="filter-shown">{{
      t('slate.filters.shown', { count: shown }, shown)
    }}</span>
  </div>
</template>

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.filters__search {
  display: flex;
  flex: 1 1 var(--search-min-w);
  align-items: center;
  gap: var(--sp-2);
  color: var(--text3);
}
.filters__search :deep(input) {
  flex: 1;
}
.filters__item {
  flex: 0 0 auto;
}
.filters__item :deep(select) {
  width: auto;
}
.filters__people {
  display: grid;
  gap: var(--sp-2);
  min-width: var(--search-min-w);
  max-height: var(--people-filter-max-h);
  overflow-y: auto;
  /* Walk F1: the same spacing as the notification panel's heading (the close button sits top right). */
  padding: var(--sp-5) var(--sp-9) var(--sp-4) var(--sp-5);
}
.filters__peopleTitle {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.filters__none {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-md);
}
.filters__person {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
}
.filters__shown {
  margin-left: auto;
  color: var(--text3);
  font-size: var(--fs-xs);
}
@media (max-width: 760px) {
  .filters__search {
    flex-basis: 100%;
  }
  .filters__item {
    flex: 1 1 40%;
  }
  .filters__item :deep(select) {
    width: 100%;
  }
}
</style>
