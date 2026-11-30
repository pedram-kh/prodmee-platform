<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Search, SlidersHorizontal, Users } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyGroupsIndex,
  v1ProjectsPeople,
  type GroupResource,
  type ProjectPersonResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmAvatar,
  PmButton,
  PmCheckbox,
  PmField,
  PmIcon,
  PmInput,
  PmPopover,
  PmSelect,
  type SelectOption,
} from '@/shared/design-system'
import FilterBar from './FilterBar.vue'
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
 * one height (the inputs' --control-h) and each select is as wide as its content. The frame, Clear
 * and "N shown" are FilterBar's, shared with the sales pipeline (P2-04 walk F3). P2-05 walk F1:
 * origin, budget, co-production and "Archived" moved under "More filters" so the bar fits one line
 * from 1280 px (below STAGE_IN_BAR).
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
// CH-008 (G4, P6 = A): the Group filter: owners and admins see every group of the company, a member
// the groups they are in (the API answers each person's own list); an external none.
const groupList = ref<GroupResource[]>([])
async function loadGroups(): Promise<void> {
  const id = company.activeId
  if (!id || props.external) return
  const response = await v1CompanyGroupsIndex()
  if (company.activeId === id && response.status === 200) groupList.value = response.data.data
}
onMounted(loadGroups)
watch(() => company.activeId, loadGroups)
const groupOptions = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyGroup')),
  ...groupList.value.map((g) => ({ value: g.id, label: g.name })),
])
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
// CH-009 F11c: "Prod type" replaced the co-production filter ("Owned" is now "Proprietary").
const prodTypes = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyProdType')),
  ...['proprietary', 'coproduction', 'service'].map((c) => ({
    value: c,
    label: t(`slate.productionType.${c}`),
  })),
])
const stages = computed<SelectOption[]>(() => [
  all(t('slate.filters.anyStage')),
  ...(slate.meta?.stages ?? []).map((code) => ({ value: code, label: labels.stage(code) })),
])

/*
 * P2-05 walk F1 (Pedram and Claude): the bar keeps Search, Format, Genre and People; Origin,
 * Budget, Co-production and Archived are under "More filters", whose button counts the ones set.
 * Clear resets them too; the address keeps every filter as before. Stage sat in the list's bar
 * while it fitted at 1280 px in Spanish (Pedram's P2-05 rule); with the design system's shell it no
 * longer does, so it is under "More filters" too (CH-001 part 4, Pedram: A; DESIGN-SYSTEM.md §12).
 */
const STAGE_IN_BAR = false
const moreActive = computed(
  () =>
    [
      !props.external && props.filters.origin,
      !props.external && props.filters.budget,
      !props.external && props.filters.prodType,
      props.filters.group,
      props.withStage && !STAGE_IN_BAR && props.filters.stage,
      props.withStage && props.filters.archived,
    ].filter(Boolean).length,
)

function choose(key: keyof ProjectFilters, value: string | boolean): void {
  emit('change', { [key]: value })
}
</script>

<template>
  <FilterBar :shown="shown" data-test="project-filters" @clear="emit('clear')">
    <label class="filters__search">
      <span class="visually-hidden">{{ t('slate.filters.search') }}</span>
      <PmIcon :icon="Search" size="sm" />
      <PmInput
        v-model="q"
        type="search"
        :placeholder="t('slate.filters.searchHint')"
        data-test="filter-search"
      />
    </label>
    <label class="filters__item" :class="{ 'filters__item--applied': filters.format }">
      <span class="visually-hidden">{{ t('slate.filters.format') }}</span>
      <PmSelect
        :model-value="filters.format"
        :options="formats"
        data-test="filter-format"
        @update:model-value="choose('format', $event)"
      />
    </label>
    <label class="filters__item" :class="{ 'filters__item--applied': filters.genre }">
      <span class="visually-hidden">{{ t('slate.filters.genre') }}</span>
      <PmSelect
        :model-value="filters.genre"
        :options="genres"
        data-test="filter-genre"
        @update:model-value="choose('genre', $event)"
      />
    </label>
    <PmPopover :label="t('slate.filters.people')">
      <template #trigger>
        <PmButton
          :icon="Users"
          class="filters__compact"
          :class="{ 'filters__compact--applied': filters.people.length > 0 }"
          data-test="filter-people"
          >{{
            filters.people.length
              ? t('slate.filters.peopleCount', { count: filters.people.length })
              : t('slate.filters.people')
          }}</PmButton
        >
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
    <label
      v-if="withStage && STAGE_IN_BAR"
      class="filters__item"
      :class="{ 'filters__item--applied': filters.stage }"
    >
      <span class="visually-hidden">{{ t('slate.filters.stage') }}</span>
      <PmSelect
        :model-value="filters.stage"
        :options="stages"
        data-test="filter-stage"
        @update:model-value="choose('stage', $event)"
      />
    </label>
    <PmPopover :label="t('slate.filters.more')" align="end">
      <template #trigger>
        <PmButton
          :icon="SlidersHorizontal"
          class="filters__compact"
          :class="{ 'filters__compact--applied': moreActive > 0 }"
          data-test="filter-more"
          >{{
            moreActive
              ? t('slate.filters.moreCount', { count: moreActive })
              : t('slate.filters.more')
          }}</PmButton
        >
      </template>
      <div class="filters__more" data-test="filter-more-panel">
        <p class="filters__peopleTitle mono">{{ t('slate.filters.more') }}</p>
        <PmField v-if="!external" :label="t('slate.filters.origin')">
          <PmSelect
            :model-value="filters.origin"
            :options="origins"
            data-test="filter-origin"
            @update:model-value="choose('origin', $event)"
          />
        </PmField>
        <PmField v-if="!external" :label="t('slate.filters.budget')">
          <PmSelect
            :model-value="filters.budget"
            :options="budgets"
            data-test="filter-budget"
            @update:model-value="choose('budget', $event)"
          />
        </PmField>
        <PmField v-if="!external" :label="t('slate.filters.prodType')">
          <PmSelect
            :model-value="filters.prodType"
            :options="prodTypes"
            data-test="filter-prod-type"
            @update:model-value="choose('prodType', $event)"
          />
        </PmField>
        <PmField v-if="groupList.length" :label="t('slate.filters.group')">
          <PmSelect
            :model-value="filters.group"
            :options="groupOptions"
            data-test="filter-group"
            @update:model-value="choose('group', $event)"
          />
        </PmField>
        <PmField v-if="withStage && !STAGE_IN_BAR" :label="t('slate.filters.stage')">
          <PmSelect
            :model-value="filters.stage"
            :options="stages"
            data-test="filter-stage"
            @update:model-value="choose('stage', $event)"
          />
        </PmField>
        <PmCheckbox
          v-if="withStage"
          :model-value="filters.archived"
          :label="t('slate.filters.archived')"
          data-test="filter-archived"
          @update:model-value="choose('archived', $event)"
        />
      </div>
    </PmPopover>
  </FilterBar>
</template>

<style scoped>
/*
 * P2-05 walk F1: the bar fits one line at 1280 px (the Board's and the list's content width). The
 * search box takes what is left down to --filter-search-min-w; the selects and the People button
 * keep the control height but use the buttons' smaller text and side padding.
 */
.filters__search {
  display: flex;
  flex: 1 1 var(--filter-search-min-w);
  align-items: center;
  gap: var(--sp-2);
  min-width: var(--filter-search-min-w);
  /* CH-001 part 3: at most 360 wide, so the row breathes; "N shown" stays at the far right. */
  max-width: var(--filter-search-max-w);
  color: var(--text3);
}
.filters__search :deep(input) {
  flex: 1;
  min-width: 0;
  padding-inline: var(--sp-3);
}
.filters__item {
  flex: 0 0 auto;
}
.filters .filters__item :deep(select) {
  width: auto;
  padding-inline: var(--sp-3);
  /* As wide as the chosen option, not the longest one (browsers without it: the longest). */
  field-sizing: content;
}
/*
 * The buttons' text size (--fs-sm, 13 since CH-001 part 2; this pointed at --fs-md, 13 before and
 * 14 after, which made the Spanish row at 1280 px one line too long). Phones keep 16px (below) so
 * iOS does not zoom into the field.
 */
.filters__search :deep(input),
.filters .filters__item :deep(select) {
  font-size: var(--fs-sm);
}
/* CH-001 part 3: the same side padding as the selects, so the Spanish row fits one line at 1280. */
.filters__compact {
  padding-inline: var(--sp-3);
}
/*
 * CH-001 part 3: an applied filter uses the applied-chip style: the accent at 8 %, an accent
 * border, the value in accent-text. Same control, same height.
 */
.filters .filters__item--applied :deep(select),
.filters .filters__compact--applied {
  border-color: var(--red-line);
  background-color: var(--red-glow);
  color: var(--red-text);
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
.filters__more {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-5) var(--sp-9) var(--sp-5) var(--sp-5);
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
@media (max-width: 760px) {
  .filters__search {
    flex-basis: 100%;
  }
  .filters__item {
    flex: 1 1 40%;
  }
  .filters .filters__item :deep(select) {
    width: 100%;
  }
  .filters__search :deep(input),
  .filters .filters__item :deep(select) {
    font-size: var(--fs-input-phone);
  }
}
</style>
