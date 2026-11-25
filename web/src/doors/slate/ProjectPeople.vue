<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { UserPlus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyMembersIndex,
  v1ProjectsPeopleDestroy,
  v1ProjectsPeopleIndex,
  v1ProjectsPeopleStore,
  type MemberResource,
  type ProjectDetailResource,
  type ProjectPersonResource,
} from '@/api/generated/prodmee'
import {
  PmAvatar,
  PmBadge,
  PmButton,
  PmField,
  PmNotice,
  PmSelect,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * Who is on the project (prototype "Project access", 2598-2607; P2-02 D4, D5): names and photos,
 * externals marked. Owners and admins add an active member or external of the company (the
 * company's member list; the server checks) and remove people. Never an email here.
 *
 * P2-02 half 2 walk G1: on a co-produced project the list is grouped by company, the owner company
 * first, each with one line saying its owners and admins also see the project (they are not listed
 * by name unless they are on it). A project with no partner keeps one plain list. Only the owner
 * company's own people can be removed here (a partner's people are the partner's to manage).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()

const people = ref<ProjectPersonResource[]>([])
const companies = ref<{ id: string; name: string }[]>([])
const grouped = computed(() => companies.value.length > 1)
const groups = computed(() =>
  grouped.value
    ? companies.value.map((c) => ({
        ...c,
        people: people.value.filter((p) => p.companyId === c.id),
      }))
    : [{ id: 'all', name: '', people: people.value }],
)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const members = ref<MemberResource[]>([])
const choice = ref('')
const saving = ref(false)

const manage = computed(() => props.project.can.managePeople)
const choices = computed<SelectOption[]>(() => {
  const on = new Set(people.value.map((p) => p.id))
  return [
    { value: '', label: t('slate.people.choose') },
    ...members.value
      .filter((m) => m.status === 'active' && !m.accountDisabled && !on.has(m.user.id))
      .map((m) => ({
        value: m.id,
        label:
          m.role === 'external' ? `${m.user.name} · ${t('slate.people.external')}` : m.user.name,
      })),
  ]
})

async function load(): Promise<void> {
  state.value = 'loading'
  const response = await v1ProjectsPeopleIndex(props.project.id)
  if (response.status === 200) {
    people.value = response.data.data
    companies.value = response.data.meta.companies
    state.value = 'ready'
  } else state.value = 'error'
}

async function loadMembers(): Promise<void> {
  if (!manage.value) return
  const found: MemberResource[] = []
  let cursor: string | null = null
  do {
    const response = await v1CompanyMembersIndex({ limit: 100, ...(cursor ? { cursor } : {}) })
    if (response.status !== 200) break
    found.push(...response.data.data)
    cursor = response.data.meta.nextCursor
  } while (cursor)
  members.value = found
}

onMounted(() => Promise.all([load(), loadMembers()]))
watch(() => props.project.id, load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)
watch(manage, loadMembers)

async function add(): Promise<void> {
  if (!choice.value) return
  saving.value = true
  fields.clear()
  const response = await v1ProjectsPeopleStore(props.project.id, { membershipId: choice.value })
  saving.value = false
  if (response.status === 200) {
    const name = members.value.find((m) => m.id === choice.value)?.user.name ?? ''
    people.value = response.data.data
    companies.value = response.data.meta.companies
    choice.value = ''
    toast.show(t('slate.people.added', { name }), 'ok')
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(person: ProjectPersonResource): Promise<void> {
  const ok = await confirm({
    title: t('slate.people.removeTitle'),
    message: t('slate.people.removeConfirm', { name: person.name, title: props.project.title }),
    confirmLabel: t('slate.people.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ProjectsPeopleDestroy(props.project.id, person.id)
  if (response.status === 200) {
    people.value = response.data.data
    companies.value = response.data.meta.companies
    toast.show(t('slate.people.removed', { name: person.name }), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="people" data-test="project-people">
    <h2 class="people__title">
      {{ t('slate.people.heading') }}
      <span class="people__count" data-test="people-count">{{ people.length }}</span>
    </h2>
    <PmNotice v-if="state === 'error'" tone="error" data-test="people-error">{{
      t('slate.people.loadFailed')
    }}</PmNotice>
    <p v-else-if="state === 'ready' && people.length === 0 && !grouped" class="people__none">
      {{ t('slate.people.none') }}
    </p>
    <div
      v-for="g in groups"
      :key="g.id"
      class="people__company"
      :data-test="grouped ? `people-company-${g.id}` : undefined"
    >
      <h3 v-if="grouped" class="people__co">{{ g.name }}</h3>
      <ul v-if="g.people.length" class="people__list">
        <li v-for="p in g.people" :key="p.id" class="people__row" :data-test="`person-${p.id}`">
          <PmAvatar
            :name="p.name"
            :src="p.photo?.sm ?? null"
            :tone="p.external ? 'external' : 'internal'"
            size="sm"
          />
          <span class="people__name">{{ p.name }}</span>
          <PmBadge v-if="p.external" tone="neutral" data-test="person-external">{{
            t('slate.people.external')
          }}</PmBadge>
          <PmButton
            v-if="manage && (g.id === 'all' || g.id === companies[0]?.id)"
            size="sm"
            variant="ghost"
            :icon="X"
            icon-only
            :label="t('slate.people.removeLabel', { name: p.name })"
            :data-test="`person-remove-${p.id}`"
            @click="remove(p)"
          />
        </li>
      </ul>
      <p v-if="grouped" class="people__managers" data-test="people-managers">
        {{ t('slate.people.managersSee', { company: g.name }) }}
      </p>
    </div>
    <form v-if="manage" class="people__add" data-test="people-add" @submit.prevent="add">
      <PmField :label="t('slate.people.addLabel')" :error="fields.error('membershipId')">
        <PmSelect v-model="choice" :options="choices" data-test="people-choice" />
      </PmField>
      <PmButton
        type="submit"
        :icon="UserPlus"
        :loading="saving"
        :disabled="!choice"
        data-test="people-add-submit"
        >{{ t('slate.people.add') }}</PmButton
      >
    </form>
  </section>
</template>

<style scoped>
.people {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
/* CH-001 Pedram's look F2: the H4 title (15/20, 600), as "Details" and "The concept". */
.people__title {
  display: flex;
  align-items: baseline;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
/* The count beside the title, as a caption. */
.people__count {
  color: var(--text3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-regular);
  font-variant-numeric: tabular-nums;
}
.people__none {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-md);
}
.people__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.people__row {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
}
.people__name {
  overflow: hidden;
  color: var(--text);
  font-size: var(--fs-md);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.people__company {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
}
.people__company + .people__company {
  padding-top: var(--sp-4);
  border-top: var(--hairline) solid var(--border);
}
.people__co {
  margin: 0;
  overflow-wrap: anywhere;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.people__managers {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.people__add {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-3);
}
.people__add > :first-child {
  flex: 1 1 var(--search-min-w);
}
</style>
