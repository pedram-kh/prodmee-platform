<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Plus } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import {
  v1BuyersIndex,
  v1PitchesIndex,
  v1PitchesUpdate,
  v1ProjectsIndex,
  type BuyerResource,
  type PitchRequestStatus,
  type PitchResource,
  type ProjectResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmCombobox,
  PmEmptyState,
  PmLiveRegion,
  PmPageHeader,
  PmSkeleton,
  PmTabs,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import BuyerDialog from './BuyerDialog.vue'
import FilterBar from './FilterBar.vue'
import PitchDialog from './PitchDialog.vue'
import SalesBoard from './SalesBoard.vue'
import ShowcasesPanel from './ShowcasesPanel.vue'

/*
 * Sales (prototype 1867–2053; P2-04, QA2, QA3, QA12): the pipeline of pitches by status and the
 * buyers. The company's own people only: an external or a partner company never reaches it (the
 * navigation hides it; opened by address, the page sends them home, and the API answers 403).
 *
 * P2-04 walk:
 * - F1: the pipeline always shows its six columns; with no pitch, a hint and New pitch sit above it.
 * - F2: the page fills the viewport (route meta `fill`) and the board takes the height left; the
 *   buyers and showcases tabs scroll inside themselves.
 * - F3: the filters are the Board's filter bar (FilterBar): side by side, Clear, "N shown".
 * - F4: each tab's primary action (New pitch, New buyer, New showcase) is the header's button, in
 *   the same place on every tab, as New project on the Board; an empty tab repeats it under its text.
 * - F5: the header's count follows the tab.
 * - F6: the filters are searchable (PmCombobox), for a company with a hundred projects.
 */
const STATUSES = ['preparing', 'sent', 'in_review', 'negotiation', 'closed', 'passed']
const { t } = useI18n()
const toast = useToast()
const company = useCompanyStore()
const router = useRouter()
const internal = computed(() => company.active !== null && company.active.role !== 'external')
watch(
  () => company.active?.role,
  (role) => {
    if (role === 'external') void router.replace('/')
  },
  { immediate: true },
)

const tab = ref('pipeline')
const tabs = computed(() => [
  { value: 'pipeline', label: t('sales.tabs.pipeline') },
  { value: 'buyers', label: t('sales.tabs.buyers') },
  { value: 'showcases', label: t('sales.tabs.showcases') },
])
const pitches = ref<PitchResource[]>([])
const buyers = ref<BuyerResource[]>([])
const projects = ref<ProjectResource[]>([])
const loading = ref(true)
const loaded = ref(false)
const announcement = ref('')
const filterProject = ref('')
const filterBuyer = ref('')

const shown = computed(() =>
  pitches.value.filter(
    (p) =>
      (!filterProject.value || p.project.id === filterProject.value) &&
      (!filterBuyer.value || p.buyer.id === filterBuyer.value),
  ),
)
function clearFilters(): void {
  filterProject.value = ''
  filterBuyer.value = ''
}
const projectFilter = computed<SelectOption[]>(() => [
  { value: '', label: t('sales.filters.allProjects') },
  ...projects.value.map((p) => ({ value: p.id, label: p.title })),
])
const buyerFilter = computed<SelectOption[]>(() => [
  { value: '', label: t('sales.filters.allBuyers') },
  ...buyers.value.map((b) => ({ value: b.id, label: b.platform })),
])

async function load(): Promise<void> {
  if (!internal.value) return
  loading.value = true
  const [p, b, pr] = await Promise.all([
    v1PitchesIndex(),
    v1BuyersIndex(),
    v1ProjectsIndex({ limit: 100 }),
  ])
  if (p.status === 200) pitches.value = p.data.data
  if (b.status === 200) buyers.value = b.data.data
  // Only the company's own projects can be pitched (QA3 = B): not those shared by a partner.
  if (pr.status === 200) projects.value = pr.data.data.filter((x) => x.audience === 'internal')
  loading.value = false
  loaded.value = true
}
onMounted(load)
watch(() => company.activeId, load)

async function move(pitch: PitchResource, status: string): Promise<void> {
  const before = pitch.status
  pitch.status = status
  const response = await v1PitchesUpdate(pitch.id, { status: status as PitchRequestStatus })
  if (response.status === 200) {
    Object.assign(pitch, response.data.data)
    announcement.value = t('sales.a11y.moved', {
      title: pitch.project.title,
      status: t(`sales.status.${status}`),
    })
  } else {
    pitch.status = before
    toast.show(t('errors.generic'), 'error')
  }
}

const editingPitch = ref<PitchResource | null>(null)
const pitchOpen = ref(false)
function openPitch(pitch: PitchResource | null): void {
  editingPitch.value = pitch
  pitchOpen.value = true
}
const editingBuyer = ref<BuyerResource | null>(null)
const buyerOpen = ref(false)
function openBuyer(buyer: BuyerResource | null): void {
  editingBuyer.value = buyer
  buyerOpen.value = true
}
const pitchesOf = (buyer: BuyerResource) => pitches.value.filter((p) => p.buyer.id === buyer.id)

const showcases = ref<InstanceType<typeof ShowcasesPanel> | null>(null)
const showcaseCount = ref(0)
const count = computed(() => {
  if (tab.value === 'buyers') {
    return t('sales.buyersCount', { count: buyers.value.length }, buyers.value.length)
  }
  if (tab.value === 'showcases') {
    return t('sales.showcasesCount', { count: showcaseCount.value }, showcaseCount.value)
  }
  return t('sales.count', { count: pitches.value.length }, pitches.value.length)
})
</script>

<template>
  <div class="sales">
    <PmPageHeader :title="t('sales.title')" :count="count">
      <template #actions>
        <PmButton
          v-if="tab === 'pipeline'"
          variant="primary"
          :icon="Plus"
          :disabled="projects.length === 0"
          data-test="new-pitch"
          @click="openPitch(null)"
          >{{ t('sales.pitch.new') }}</PmButton
        >
        <PmButton
          v-else-if="tab === 'buyers'"
          variant="primary"
          :icon="Plus"
          data-test="new-buyer"
          @click="openBuyer(null)"
          >{{ t('sales.buyers.new') }}</PmButton
        >
        <PmButton
          v-else
          variant="primary"
          :icon="Plus"
          :disabled="projects.length === 0"
          data-test="new-showcase"
          @click="showcases?.edit(null)"
          >{{ t('showcases.new') }}</PmButton
        >
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="loading && !loaded" :lines="4" />
    <PmTabs v-else v-model="tab" :tabs="tabs" :label="t('sales.title')" fill>
      <template #pipeline>
        <div class="sales__pane">
          <FilterBar
            :shown="shown.length"
            test-prefix="sales-filter"
            data-test="sales-filters"
            @clear="clearFilters"
          >
            <PmCombobox
              v-model="filterProject"
              fit
              :options="projectFilter"
              :aria-label="t('sales.filters.project')"
              data-test="sales-filter-project"
            />
            <PmCombobox
              v-model="filterBuyer"
              fit
              :options="buyerFilter"
              :aria-label="t('sales.filters.buyer')"
              data-test="sales-filter-buyer"
            />
          </FilterBar>
          <div v-if="pitches.length === 0" class="sales__hint" data-test="sales-empty">
            <div class="sales__hintText">
              <p class="sales__hintTitle">{{ t('sales.emptyTitle') }}</p>
              <p class="sales__hintBody">{{ t('sales.emptyText') }}</p>
            </div>
            <PmButton
              variant="primary"
              :icon="Plus"
              :disabled="projects.length === 0"
              data-test="new-pitch-empty"
              @click="openPitch(null)"
              >{{ t('sales.pitch.new') }}</PmButton
            >
          </div>
          <SalesBoard
            :pitches="shown"
            :statuses="STATUSES"
            @move="move"
            @open="openPitch"
            @announce="announcement = $event"
          />
        </div>
      </template>
      <template #buyers>
        <div class="sales__scroll" data-test="buyers-scroll">
          <PmEmptyState
            v-if="buyers.length === 0"
            :title="t('sales.buyers.emptyTitle')"
            :text="t('sales.buyers.emptyText')"
            data-test="buyers-empty"
          >
            <PmButton
              variant="primary"
              :icon="Plus"
              data-test="new-buyer-empty"
              @click="openBuyer(null)"
              >{{ t('sales.buyers.new') }}</PmButton
            >
          </PmEmptyState>
          <ul v-else class="buyers" data-test="buyers-list">
            <li v-for="buyer in buyers" :key="buyer.id" class="buyer" :data-buyer="buyer.id">
              <button
                type="button"
                class="buyer__open"
                data-test="buyer-open"
                @click="openBuyer(buyer)"
              >
                <span class="buyer__name">{{ buyer.platform }}</span>
                <span class="buyer__meta">{{
                  [buyer.contact, buyer.contactRole, buyer.territory].filter(Boolean).join(' · ')
                }}</span>
              </button>
              <p class="buyer__pitches">
                {{ t('sales.buyers.pitchesWith', { count: buyer.pitchCount }, buyer.pitchCount) }}
              </p>
              <ul v-if="pitchesOf(buyer).length" class="buyer__chips">
                <li v-for="p in pitchesOf(buyer)" :key="p.id">
                  <button type="button" class="buyer__chip" @click="openPitch(p)">
                    {{ p.project.title }} · {{ t(`sales.status.${p.status}`) }}
                  </button>
                </li>
              </ul>
            </li>
          </ul>
        </div>
      </template>
      <template #showcases>
        <div class="sales__scroll" data-test="showcases-scroll">
          <ShowcasesPanel ref="showcases" :projects="projects" @count="showcaseCount = $event" />
        </div>
      </template>
    </PmTabs>
    <PitchDialog
      v-model:open="pitchOpen"
      :pitch="editingPitch"
      :projects="projects"
      :buyers="buyers"
      :statuses="STATUSES"
      @saved="load"
      @buyer-added="load"
    />
    <BuyerDialog v-model:open="buyerOpen" :buyer="editingBuyer" @saved="load" />
    <PmLiveRegion :message="announcement" />
  </div>
</template>

<style scoped>
.sales {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-5);
  min-width: 0;
  min-height: 0;
}
.sales__pane {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-4);
  min-width: 0;
  min-height: 0;
}
/* The buyers and showcases tabs scroll inside the filled page; room for focus rings at the edges. */
.sales__scroll {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: var(--sp-1) var(--sp-1) var(--sp-6);
  margin: calc(var(--sp-1) * -1);
}
.sales__hint {
  display: flex;
  flex: none;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-4);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-lg);
}
.sales__hintText {
  display: grid;
  gap: var(--sp-1);
  min-width: 0;
}
.sales__hintTitle {
  margin: 0;
  color: var(--text);
  font-weight: var(--fw-bold);
}
.sales__hintBody {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.buyers {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.buyer {
  display: grid;
  gap: var(--sp-2);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.buyer__open {
  display: grid;
  gap: var(--sp-1);
  padding: 0;
  border: 0;
  background: none;
  color: var(--text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.buyer__open:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.buyer__name {
  font-weight: var(--fw-bold);
}
.buyer__meta,
.buyer__pitches {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
}
.buyer__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.buyer__chip {
  padding: var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-round);
  background: var(--card2);
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
  cursor: pointer;
}
.buyer__chip:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
