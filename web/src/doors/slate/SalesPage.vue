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
  PmEmptyState,
  PmLiveRegion,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmTabs,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import BuyerDialog from './BuyerDialog.vue'
import PitchDialog from './PitchDialog.vue'
import SalesBoard from './SalesBoard.vue'
import ShowcasesPanel from './ShowcasesPanel.vue'

/*
 * Sales (prototype 1867–2053; P2-04, QA2, QA3, QA12): the pipeline of pitches by status and the
 * buyers. The company's own people only: an external or a partner company never reaches it (the
 * navigation hides it; opened by address, the page sends them home, and the API answers 403).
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
</script>

<template>
  <div class="sales">
    <PmPageHeader
      :title="t('sales.title')"
      :count="t('sales.count', { count: pitches.length }, pitches.length)"
    >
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
      </template>
    </PmPageHeader>
    <PmSkeleton v-if="loading" :lines="4" />
    <PmTabs v-else v-model="tab" :tabs="tabs" :label="t('sales.title')">
      <template #pipeline>
        <div class="sales__filters">
          <PmSelect
            v-model="filterProject"
            size="sm"
            :options="projectFilter"
            :aria-label="t('sales.filters.project')"
            data-test="sales-filter-project"
          />
          <PmSelect
            v-model="filterBuyer"
            size="sm"
            :options="buyerFilter"
            :aria-label="t('sales.filters.buyer')"
            data-test="sales-filter-buyer"
          />
        </div>
        <PmEmptyState
          v-if="pitches.length === 0"
          :title="t('sales.emptyTitle')"
          :text="t('sales.emptyText')"
          data-test="sales-empty"
        />
        <SalesBoard
          v-else
          :pitches="shown"
          :statuses="STATUSES"
          @move="move"
          @open="openPitch"
          @announce="announcement = $event"
        />
      </template>
      <template #buyers>
        <PmEmptyState
          v-if="buyers.length === 0"
          :title="t('sales.buyers.emptyTitle')"
          :text="t('sales.buyers.emptyText')"
          data-test="buyers-empty"
        />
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
      </template>
      <template #showcases>
        <ShowcasesPanel :projects="projects" />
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
}
.sales__filters {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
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
