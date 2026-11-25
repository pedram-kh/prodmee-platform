<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { LogOut, UserPlus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyMembersIndex,
  v1CompanyPartnershipsLeave,
  v1ProjectsPartnerPeopleDestroy,
  v1ProjectsPartnerPeopleIndex,
  v1ProjectsPartnerPeopleStore,
  type MemberResource,
  type ProjectDetailResource,
  type ProjectPersonResource,
} from '@/api/generated/prodmee'
import {
  PmAvatar,
  PmButton,
  PmField,
  PmSelect,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * A project another company shares with yours (P2-02 half 2, D9, D10, P16 = B): who shares it and
 * with what access; your owners and admins choose which of your members work on it (never your
 * externals) and can leave the co-production. The owner company keeps control of everything else.
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const router = useRouter()
const fields = useFieldErrors()

const people = ref<ProjectPersonResource[]>([])
const members = ref<MemberResource[]>([])
const choice = ref('')
const saving = ref(false)
const manage = computed(() => props.project.can.managePartnerPeople)
const choices = computed<SelectOption[]>(() => {
  const on = new Set(people.value.map((p) => p.id))
  return [
    { value: '', label: t('slate.people.choose') },
    ...members.value
      .filter((m) => m.status === 'active' && m.role === 'member' && !on.has(m.user.id))
      .map((m) => ({ value: m.id, label: m.user.name })),
  ]
})

async function load(): Promise<void> {
  if (!manage.value) return
  const [mine, all] = await Promise.all([
    v1ProjectsPartnerPeopleIndex(props.project.id),
    v1CompanyMembersIndex({ limit: 100 }),
  ])
  if (mine.status === 200) people.value = mine.data.data
  if (all.status === 200) members.value = all.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function add(): Promise<void> {
  if (!choice.value) return
  saving.value = true
  fields.clear()
  const response = await v1ProjectsPartnerPeopleStore(props.project.id, {
    membershipId: choice.value,
  })
  saving.value = false
  if (response.status === 200) {
    people.value = response.data.data
    choice.value = ''
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(person: ProjectPersonResource): Promise<void> {
  const response = await v1ProjectsPartnerPeopleDestroy(props.project.id, person.id)
  if (response.status === 200) people.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}

async function leave(): Promise<void> {
  const partnership = props.project.partnership
  if (!partnership) return
  const ok = await confirm({
    title: t('partners.leaveTitle'),
    message: t('partners.leaveConfirm', {
      title: props.project.title,
      owner: props.project.sharedBy?.name ?? '',
    }),
    confirmLabel: t('partners.leave'),
    danger: true,
  })
  if (!ok) return
  const response = await v1CompanyPartnershipsLeave(partnership.id)
  if (response.status === 204) {
    toast.show(t('partners.left', { title: props.project.title }), 'ok')
    void router.replace({ name: 'slate-board' })
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="shared" data-test="shared-project">
    <div class="shared__head">
      <p class="shared__by">
        {{
          t(
            project.partnership?.access === 'edit' ? 'partners.sharedEdit' : 'partners.sharedRead',
            {
              owner: project.sharedBy?.name ?? '',
            },
          )
        }}
      </p>
      <PmButton
        v-if="project.can.leave"
        size="sm"
        variant="danger"
        :icon="LogOut"
        data-test="partnership-leave"
        @click="leave"
        >{{ t('partners.leave') }}</PmButton
      >
    </div>
    <template v-if="manage">
      <h3 class="shared__title mono">{{ t('partners.yourPeople') }}</h3>
      <p v-if="people.length === 0" class="shared__none">{{ t('partners.yourPeopleNone') }}</p>
      <ul v-else class="shared__list">
        <li
          v-for="p in people"
          :key="p.id"
          class="shared__row"
          :data-test="`partner-person-${p.id}`"
        >
          <PmAvatar :name="p.name" :src="p.photo?.sm ?? null" size="sm" />
          <span class="shared__name">{{ p.name }}</span>
          <PmButton
            size="sm"
            variant="ghost"
            :icon="X"
            icon-only
            :label="t('slate.people.removeLabel', { name: p.name })"
            :data-test="`partner-person-remove-${p.id}`"
            @click="remove(p)"
          />
        </li>
      </ul>
      <form class="shared__add" data-test="partner-people-add" @submit.prevent="add">
        <PmField :label="t('partners.addYourPerson')" :error="fields.error('membershipId')">
          <PmSelect v-model="choice" :options="choices" data-test="partner-people-choice" />
        </PmField>
        <PmButton
          type="submit"
          :icon="UserPlus"
          :loading="saving"
          :disabled="!choice"
          data-test="partner-people-submit"
          >{{ t('slate.people.add') }}</PmButton
        >
      </form>
    </template>
  </section>
</template>

<style scoped>
.shared {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-left: var(--bw-accent) solid var(--info);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.shared__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.shared__by {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
}
.shared__title {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.shared__none {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-md);
}
.shared__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.shared__row {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
}
.shared__name {
  flex: 1;
  color: var(--text);
  font-size: var(--fs-md);
}
.shared__add {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-3);
}
.shared__add > :first-child {
  flex: 1 1 var(--search-min-w);
}
</style>
