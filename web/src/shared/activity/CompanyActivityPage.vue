<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { History } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyActivity,
  v1CompanyMembersIndex,
  type ActivityEntryResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmButton,
  PmCard,
  PmEmptyState,
  PmField,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  type SelectOption,
} from '@/shared/design-system'
import { fullDate, relativeTime } from '@/shared/time'
import { COMPANY_EVENTS, activityText } from './activityText'

/*
 * The company's activity (P1-05, D4; the prototype's "Recent activity" table, 4197-4218, and the
 * greenlight log's who · what · when, 6691-6694): owners and admins; filter by event and person;
 * newest first, "Load more".
 */
const { t, locale } = useI18n()
const company = useCompanyStore()
const manages = computed(() => company.active?.role === 'owner' || company.active?.role === 'admin')
const entries = ref<ActivityEntryResource[]>([])
const cursor = ref<string | null>(null)
const loaded = ref(false)
const event = ref('')
const actor = ref('')
const people = ref<SelectOption[]>([])

const events = computed<SelectOption[]>(() => [
  { value: '', label: t('activity.filters.all') },
  ...COMPANY_EVENTS.map((code) => ({ value: code, label: t(`activity.eventNames.${code}`) })),
])
const persons = computed<SelectOption[]>(() => [
  { value: '', label: t('activity.filters.all') },
  ...people.value,
])

async function load(more = false): Promise<void> {
  if (!manages.value) return
  const response = await v1CompanyActivity({
    limit: 50,
    ...(event.value ? { event: event.value as never } : {}),
    ...(actor.value ? { actor: actor.value } : {}),
    ...(more && cursor.value ? { cursor: cursor.value } : {}),
  })
  if (response.status !== 200) return
  entries.value = more ? [...entries.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor ?? null
  loaded.value = true
}

async function loadPeople(): Promise<void> {
  const members = await v1CompanyMembersIndex({ limit: 100 })
  if (members.status === 200) {
    people.value = members.data.data.map((m) => ({ value: m.user.id, label: m.user.name }))
  }
}

// On a direct page load the companies arrive after the page mounts: load once the role is known.
watch(
  manages,
  (allowed) => {
    if (!allowed) return
    void load()
    void loadPeople()
  },
  { immediate: true },
)
watch([event, actor], () => void load())
watch(
  () => company.activeId,
  () => void load(),
)
</script>

<template>
  <div class="page">
    <PmPageHeader :title="t('activity.title')" />
    <PmCard v-if="!manages" data-test="activity-forbidden">
      <PmEmptyState :title="t('errors.forbidden')" />
    </PmCard>
    <template v-else>
      <div class="filters">
        <PmField :label="t('activity.filters.event')">
          <PmSelect v-model="event" :options="events" data-test="activity-event" />
        </PmField>
        <PmField :label="t('activity.filters.person')">
          <PmSelect v-model="actor" :options="persons" data-test="activity-person" />
        </PmField>
      </div>
      <PmSkeleton v-if="!loaded" />
      <PmCard v-else-if="entries.length === 0">
        <PmEmptyState :title="t('activity.empty')" :icon="History" />
      </PmCard>
      <PmCard v-else :padded="false">
        <ul class="log" data-test="activity-list">
          <li v-for="e in entries" :key="e.id" class="log__row" :data-test="`activity-${e.event}`">
            <span class="log__text">{{ activityText(e, t) }}</span>
            <time
              class="log__time"
              :datetime="e.createdAt"
              :title="fullDate(e.createdAt, locale)"
              >{{ relativeTime(e.createdAt, locale) }}</time
            >
          </li>
        </ul>
      </PmCard>
      <PmButton v-if="cursor" data-test="activity-more" @click="load(true)">{{
        t('activity.loadMore')
      }}</PmButton>
    </template>
  </div>
</template>

<style scoped>
.page {
  display: grid;
  gap: var(--sp-5);
}
.filters {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-5);
}
.log {
  margin: 0;
  padding: 0;
  list-style: none;
}
.log__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--sp-5);
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
}
.log__row:last-child {
  border-bottom: 0;
}
.log__time {
  flex: none;
  color: var(--text3);
  font-size: var(--fs-xs);
  white-space: nowrap;
}
@media (max-width: 760px) {
  .filters {
    grid-template-columns: 1fr;
  }
  .log__row {
    flex-direction: column;
    gap: var(--sp-1);
  }
}
</style>
