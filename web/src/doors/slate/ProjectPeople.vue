<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Users, UserPlus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyGroupsIndex,
  v1CompanyMembersIndex,
  v1ProjectsGroupsDestroy,
  v1ProjectsGroupsIndex,
  v1ProjectsGroupsStore,
  v1ProjectsPeopleDestroy,
  v1ProjectsPeopleIndex,
  v1ProjectsPeopleStore,
  type GroupResource,
  type MemberResource,
  type ProjectDetailResource,
  type ProjectGroupResource,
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
 *
 * CH-008 (G3, P7 = A): groups. A person a group brings is listed once, "via Mexico" (or "also via
 * Mexico" when also on the project themself); only people on it themself have a remove button. The
 * project's groups are listed below the people (the project's own company only; a shared project
 * shows none): owners and admins add a group of the company and take one off.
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

// CH-008: the project's groups (null: not this company's to show, e.g. a shared project) and, for
// owners and admins, the company's groups to add.
const projectGroups = ref<ProjectGroupResource[] | null>(null)
const companyGroups = ref<GroupResource[]>([])
const groupChoice = ref('')
const groupChoices = computed<SelectOption[]>(() => {
  const on = new Set((projectGroups.value ?? []).map((g) => g.id))
  return [
    { value: '', label: t('slate.people.chooseGroup') },
    ...companyGroups.value
      .filter((g) => !on.has(g.id))
      .map((g) => ({ value: g.id, label: g.name })),
  ]
})
async function loadGroups(): Promise<void> {
  const response = await v1ProjectsGroupsIndex(props.project.id)
  projectGroups.value = response.status === 200 ? response.data.data : null
  if (manage.value && projectGroups.value !== null) {
    const all = await v1CompanyGroupsIndex()
    companyGroups.value = all.status === 200 ? all.data.data : []
  }
}
function viaLine(p: ProjectPersonResource): string {
  if (!p.via?.length) return ''
  return t(p.direct ? 'slate.people.alsoVia' : 'slate.people.via', { groups: p.via.join(', ') })
}
async function addGroup(): Promise<void> {
  if (!groupChoice.value) return
  saving.value = true
  const id = groupChoice.value
  const response = await v1ProjectsGroupsStore(props.project.id, { groupId: id })
  saving.value = false
  if (response.status === 200) {
    projectGroups.value = response.data.data
    const name = companyGroups.value.find((g) => g.id === id)?.name ?? ''
    groupChoice.value = ''
    toast.show(t('slate.people.groupAdded', { name }), 'ok')
    await load()
  } else toast.show(t('errors.generic'), 'error')
}
async function removeGroup(group: ProjectGroupResource): Promise<void> {
  const ok = await confirm({
    title: t('slate.people.removeGroupTitle'),
    message: t('slate.people.removeGroupConfirm', { name: group.name, title: props.project.title }),
    confirmLabel: t('slate.people.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ProjectsGroupsDestroy(props.project.id, group.id)
  if (response.status === 200) {
    projectGroups.value = response.data.data
    toast.show(t('slate.people.groupRemoved', { name: group.name }), 'ok')
    await load()
  } else toast.show(t('errors.generic'), 'error')
}

onMounted(() => Promise.all([load(), loadMembers(), loadGroups()]))
watch(
  () => props.project.id,
  () => Promise.all([load(), loadGroups()]),
)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(() => Promise.all([load(), loadGroups()]))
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
          <span v-if="p.via?.length" class="people__via" data-test="person-via">{{
            viaLine(p)
          }}</span>
          <PmBadge v-if="p.external" tone="neutral" data-test="person-external">{{
            t('slate.people.external')
          }}</PmBadge>
          <PmButton
            v-if="manage && p.direct !== false && (g.id === 'all' || g.id === companies[0]?.id)"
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
    <div
      v-if="projectGroups !== null && (projectGroups.length || (manage && companyGroups.length))"
      class="people__groups"
      data-test="project-groups"
    >
      <h3 class="people__co">{{ t('slate.people.groups') }}</h3>
      <p v-if="projectGroups.length === 0" class="people__managers">
        {{ t('slate.people.noGroups') }}
      </p>
      <ul v-else class="people__list">
        <li
          v-for="g in projectGroups"
          :key="g.id"
          class="people__row"
          :data-test="`project-group-${g.name}`"
        >
          <span class="people__group-icon" aria-hidden="true"><Users :size="16" /></span>
          <span class="people__name">{{ g.name }}</span>
          <span class="people__via">{{ t('slate.people.groupCount', { count: g.count }) }}</span>
          <PmButton
            v-if="manage"
            size="sm"
            variant="ghost"
            :icon="X"
            icon-only
            :label="t('slate.people.removeGroupLabel', { name: g.name })"
            data-test="project-group-remove"
            @click="removeGroup(g)"
          />
        </li>
      </ul>
      <form
        v-if="manage && companyGroups.length"
        class="people__add"
        data-test="groups-add"
        @submit.prevent="addGroup"
      >
        <PmField :label="t('slate.people.addGroupLabel')">
          <PmSelect v-model="groupChoice" :options="groupChoices" data-test="groups-choice" />
        </PmField>
        <PmButton
          type="submit"
          :icon="Users"
          :loading="saving"
          :disabled="!groupChoice"
          data-test="groups-add-submit"
          >{{ t('slate.people.addGroup') }}</PmButton
        >
      </form>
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
.people__via {
  flex: none;
  color: var(--text3);
  font-size: var(--fs-sm);
  white-space: nowrap;
}
.people__groups {
  display: grid;
  gap: var(--sp-2);
  padding-top: var(--sp-4);
  border-top: var(--hairline) solid var(--border);
}
.people__group-icon {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: var(--avatar-sm);
  height: var(--avatar-sm);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text2);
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
