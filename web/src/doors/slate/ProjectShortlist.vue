<script setup lang="ts">
import type { StatusKey } from '@/shared/design-system'
import { computed, onMounted, reactive, ref } from 'vue'
import { Plus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  TalentCandidateRequestCategory,
  TalentCandidateRequestStatus,
  v1ProjectsShortlistDestroy,
  v1ProjectsShortlistIndex,
  v1ProjectsShortlistStore,
  v1ProjectsShortlistUpdate,
  type ProjectDetailResource,
  type TalentCandidateResource,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmField,
  PmInput,
  PmSelect,
  PmSkeleton,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * The talent shortlist (P2-05 B-S3; prototype 3624–3649): directors, cast and producers being
 * approached, each with a role, a note and a status. Differs from the prototype: the status is picked
 * from a menu, never cycled by a tap (QB12 = B); externals never see it (QB1 = B). An "AI suggestion
 * — verify" badge marks a name Sícala suggested (P2-06 writes them).
 */
type Category = keyof typeof TalentCandidateRequestCategory
type Status = keyof typeof TalentCandidateRequestStatus
const CATEGORIES = Object.values(TalentCandidateRequestCategory) as Category[]

const props = defineProps<{ project: ProjectDetailResource }>()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const names = ref<TalentCandidateResource[] | null>(null)
const forms = reactive(
  Object.fromEntries(CATEGORIES.map((c) => [c, { name: '', role: '' }])) as Record<
    Category,
    { name: string; role: string }
  >,
)
const adding = ref<Category | null>(null)

const statuses = computed<SelectOption[]>(() =>
  Object.values(TalentCandidateRequestStatus).map((s) => ({
    value: s,
    label: t(`shortlist.statuses.${s}`),
  })),
)
const of = (category: Category) => (names.value ?? []).filter((n) => n.category === category)

async function load(): Promise<void> {
  const response = await v1ProjectsShortlistIndex(props.project.id)
  if (response.status === 200) names.value = response.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function add(category: Category): Promise<void> {
  const form = forms[category]
  if (!form.name.trim()) return
  adding.value = category
  fields.clear()
  const response = await v1ProjectsShortlistStore(props.project.id, {
    category,
    name: form.name,
    role: form.role.trim() || null,
  })
  adding.value = null
  if (response.status === 201) {
    Object.assign(form, { name: '', role: '' })
    await load()
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function setStatus(candidate: TalentCandidateResource, status: string): Promise<void> {
  const response = await v1ProjectsShortlistUpdate(props.project.id, candidate.id, {
    status: status as Status,
  })
  if (response.status === 200) Object.assign(candidate, response.data.data)
  else toast.show(t('errors.generic'), 'error')
}

async function remove(candidate: TalentCandidateResource): Promise<void> {
  const response = await v1ProjectsShortlistDestroy(props.project.id, candidate.id)
  if (response.status === 204) await load()
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="depth shortlist" data-test="shortlist">
    <div class="depth__head">
      <h2 class="depth__title mono">{{ t('shortlist.title') }}</h2>
      <span v-if="names" class="depth__figure mono">{{
        t('shortlist.count', { count: names.length }, names.length)
      }}</span>
    </div>
    <PmSkeleton v-if="!names" :lines="2" />
    <template v-else>
      <div
        v-for="category in CATEGORIES"
        :key="category"
        class="depth__group"
        :data-test="`shortlist-${category}`"
      >
        <h3 class="depth__subtitle">{{ t(`shortlist.categories.${category}`) }}</h3>
        <ul v-if="of(category).length" class="depth__list">
          <li
            v-for="candidate in of(category)"
            :key="candidate.id"
            class="depth__row shortlist__row"
            data-test="shortlist-name"
          >
            <div class="shortlist__who">
              <span class="depth__name">{{ candidate.name }}</span>
              <span v-if="candidate.role || candidate.note" class="depth__meta">
                {{ [candidate.role, candidate.note].filter(Boolean).join(' · ') }}
              </span>
            </div>
            <PmBadge
              v-if="candidate.source === 'ai'"
              status="ai.suggestion"
              data-test="shortlist-ai"
            />
            <PmSelect
              v-if="candidate.can.edit"
              :model-value="candidate.status"
              :options="statuses"
              size="sm"
              :aria-label="t('shortlist.statusOf', { name: candidate.name })"
              class="shortlist__status"
              data-test="shortlist-status"
              @update:model-value="setStatus(candidate, $event)"
            />
            <PmBadge
              v-else
              :status="`shortlist.${candidate.status}` as StatusKey"
              data-test="shortlist-status-read"
            />
            <PmButton
              v-if="candidate.can.remove"
              size="sm"
              variant="ghost"
              :icon="X"
              icon-only
              :label="t('shortlist.remove', { name: candidate.name })"
              data-test="shortlist-remove"
              @click="remove(candidate)"
            />
          </li>
        </ul>
        <p v-else class="depth__empty">{{ t('shortlist.empty') }}</p>
        <form
          v-if="project.can.editShortlist"
          class="shortlist__add"
          :data-test="`shortlist-form-${category}`"
          @submit.prevent="add(category)"
        >
          <PmField :label="t('shortlist.name')" :error="fields.error('name')">
            <PmInput v-model="forms[category].name" data-test="shortlist-new-name" />
          </PmField>
          <PmField :label="t('shortlist.role')">
            <PmInput
              v-model="forms[category].role"
              :placeholder="t('shortlist.roleHint')"
              data-test="shortlist-new-role"
            />
          </PmField>
          <PmButton
            type="submit"
            :icon="Plus"
            :loading="adding === category"
            data-test="shortlist-add"
            >{{ t('shortlist.add') }}</PmButton
          >
        </form>
      </div>
    </template>
  </section>
</template>

<style src="./depth.css"></style>
<style scoped>
/*
 * P2-05 walk F2: one compact line per name on desktop: name and role on the left, the status menu
 * as wide as its content and the remove button on the right; the Add button (normal size) beside
 * its two fields. At phone width the row and the form wrap.
 */
.shortlist__row {
  flex-wrap: nowrap;
  padding: var(--sp-2) var(--sp-4);
}
.shortlist__who {
  display: flex;
  flex: 1;
  flex-wrap: wrap;
  align-items: baseline;
  column-gap: var(--sp-3);
  min-width: 0;
}
.shortlist__row .shortlist__status {
  flex: 0 0 auto;
  width: auto;
  field-sizing: content;
}
.shortlist__add {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
  align-items: end;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  .shortlist__row {
    flex-wrap: wrap;
  }
  .shortlist__who {
    flex-basis: 100%;
  }
  .shortlist__add {
    grid-template-columns: 1fr;
  }
}
</style>
