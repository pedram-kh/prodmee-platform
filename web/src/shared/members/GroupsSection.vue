<script setup lang="ts">
import { computed, ref } from 'vue'
import { Pencil, Plus, Trash2, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyGroupsDestroy,
  v1CompanyGroupsMembersDestroy,
  v1CompanyGroupsMembersStore,
  v1CompanyGroupsStore,
  v1CompanyGroupsUpdate,
  type GroupResource,
  type MemberResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import {
  PmButton,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmSelect,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'

/*
 * CH-008, G1–G2 (Pedram 2026-11-30): the company's groups on the Team page, between the members and
 * the invitations. Owners and admins create, rename and remove groups and put owners, admins and
 * members in them (never an external, G2); the API is the authority. Each group: its name, how many
 * projects it is on, its people as chips. Removing asks first, naming what is lost (P1 = A).
 */
const props = defineProps<{ groups: GroupResource[]; members: MemberResource[] }>()
const emit = defineEmits<{ changed: [groups: GroupResource[]] }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const busy = ref(false)
const failure = ref<string | null>(null)
// One dialog for New and Rename: `editing` is the group renamed, or null for a new one.
const dialogOpen = ref(false)
const editing = ref<GroupResource | null>(null)
const name = ref('')
const adding = ref<Record<string, string>>({})

const candidates = computed(() =>
  props.members.filter(
    (m) =>
      m.status === 'active' && (m.role === 'owner' || m.role === 'admin' || m.role === 'member'),
  ),
)
function options(group: GroupResource): SelectOption[] {
  const inGroup = new Set(group.people.map((p) => p.userId))
  return [
    { value: '', label: t('groups.addPerson') },
    ...candidates.value
      .filter((m) => !inGroup.has(m.user.id))
      .map((m) => ({ value: m.id, label: m.user.name })),
  ]
}

async function run(call: () => Promise<{ status: number; data: unknown }>, ok?: string) {
  busy.value = true
  failure.value = null
  try {
    const response = await call()
    if (response.status === 200) {
      emit('changed', (response.data as { data: GroupResource[] }).data)
      if (ok) toast.show(ok, 'ok')
      return true
    }
    failure.value = t(errorMessageKey(response.data, response.status))
    return false
  } finally {
    busy.value = false
  }
}

function openNew() {
  editing.value = null
  name.value = ''
  failure.value = null
  dialogOpen.value = true
}
function openRename(group: GroupResource) {
  editing.value = group
  name.value = group.name
  failure.value = null
  dialogOpen.value = true
}
async function save() {
  const group = editing.value
  const ok = group
    ? await run(() => v1CompanyGroupsUpdate(group.id, { name: name.value }), t('groups.renamed'))
    : await run(() => v1CompanyGroupsStore({ name: name.value }), t('groups.created'))
  if (ok) dialogOpen.value = false
}
async function remove(group: GroupResource) {
  const ok = await confirm({
    title: t('groups.removeTitle', { name: group.name }),
    message: t('groups.removeConfirm', { projects: group.projects, people: group.people.length }),
    confirmLabel: t('groups.remove'),
    danger: true,
  })
  if (ok) await run(() => v1CompanyGroupsDestroy(group.id), t('groups.removed'))
}
async function addPerson(group: GroupResource, membershipId: string) {
  adding.value[group.id] = ''
  if (membershipId)
    await run(
      () => v1CompanyGroupsMembersStore(group.id, { membershipId }),
      t('groups.personAdded'),
    )
}
async function removePerson(group: GroupResource, userId: string) {
  await run(() => v1CompanyGroupsMembersDestroy(group.id, userId))
}
</script>

<template>
  <section class="groups" aria-labelledby="groups-title" data-test="groups">
    <div class="groups__head">
      <h2 id="groups-title" class="groups__heading">{{ t('groups.title') }}</h2>
      <PmButton :icon="Plus" variant="soft" size="sm" data-test="group-new" @click="openNew">{{
        t('groups.new')
      }}</PmButton>
    </div>
    <p class="groups__lede">{{ t('groups.lede') }}</p>
    <PmNotice v-if="failure && !dialogOpen" tone="error" data-test="groups-failure">{{
      failure
    }}</PmNotice>
    <p v-if="groups.length === 0" class="groups__none" data-test="groups-empty">
      {{ t('groups.empty') }}
    </p>
    <ul v-else class="groups__list">
      <li
        v-for="group in groups"
        :key="group.id"
        class="groups__group"
        :data-test="`group-${group.name}`"
      >
        <div class="groups__row">
          <span class="groups__name">{{ group.name }}</span>
          <span class="groups__count">{{
            t('groups.count', { people: group.people.length, projects: group.projects })
          }}</span>
          <span class="groups__actions">
            <PmButton
              :icon="Pencil"
              icon-only
              size="sm"
              :label="t('groups.rename')"
              data-test="group-rename"
              @click="openRename(group)"
            />
            <PmButton
              :icon="Trash2"
              icon-only
              size="sm"
              variant="danger"
              :label="t('groups.remove')"
              data-test="group-remove"
              @click="remove(group)"
            />
          </span>
        </div>
        <ul class="groups__people">
          <li
            v-for="person in group.people"
            :key="person.userId"
            class="groups__chip"
            data-test="group-person"
          >
            {{ person.name }}
            <button
              type="button"
              class="groups__chip-x"
              :aria-label="t('groups.removePerson', { name: person.name, group: group.name })"
              :title="t('groups.removePerson', { name: person.name, group: group.name })"
              :disabled="busy"
              data-test="group-person-remove"
              @click="removePerson(group, person.userId)"
            >
              <X :size="12" aria-hidden="true" />
            </button>
          </li>
          <li class="groups__add">
            <PmSelect
              :model-value="adding[group.id] ?? ''"
              :options="options(group)"
              size="sm"
              :aria-label="t('groups.addPersonTo', { group: group.name })"
              :disabled="busy"
              data-test="group-add-person"
              @update:model-value="(v: string) => addPerson(group, v)"
            />
          </li>
        </ul>
      </li>
    </ul>

    <PmDialog
      v-model:open="dialogOpen"
      :title="editing ? t('groups.renameTitle', { name: editing.name }) : t('groups.newTitle')"
    >
      <form id="group-form" class="groups__form" data-test="group-form" @submit.prevent="save">
        <PmField :label="t('groups.name')" required>
          <PmInput v-model="name" maxlength="80" data-test="group-name" />
        </PmField>
        <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
      </form>
      <template #footer>
        <PmButton @click="dialogOpen = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          form="group-form"
          variant="primary"
          :loading="busy"
          data-test="group-save"
          >{{ editing ? t('groups.rename') : t('groups.create') }}</PmButton
        >
      </template>
    </PmDialog>
  </section>
</template>

<style scoped>
.groups {
  display: grid;
  gap: var(--sp-4);
}
.groups__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-4);
}
.groups__heading {
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.groups__lede,
.groups__none {
  color: var(--text2);
}
.groups__list {
  display: grid;
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.groups__group {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-md);
  background: var(--card);
}
.groups__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.groups__name {
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.groups__count {
  color: var(--text3);
  font-size: var(--fs-sm);
}
.groups__actions {
  display: inline-flex;
  gap: var(--sp-2);
  margin-left: auto;
}
.groups__people {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.groups__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  padding: var(--sp-1) var(--sp-2) var(--sp-1) var(--sp-3);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text);
  font-size: var(--fs-sm);
}
.groups__chip-x {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.groups__chip-x:hover {
  color: var(--text);
}
.groups__chip-x:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.groups__add {
  min-width: 12rem;
}
.groups__form {
  display: grid;
  gap: var(--sp-6);
}
</style>
