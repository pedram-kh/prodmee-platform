<script setup lang="ts">
import { computed, onMounted, ref, type Component } from 'vue'
import { Plus } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import {
  v1CompanyInvitationsIndex,
  v1CompanyInvitationsResend,
  v1CompanyInvitationsRevoke,
  v1CompanyInvitationsStore,
  v1CompanyMembersDisable,
  v1CompanyMembersEnable,
  v1CompanyMembersIndex,
  v1CompanyMembersUpdate,
  v1CompanyShow,
  v1CompanyGroupsIndex,
  v1GreenlightCommitteeDestroy,
  v1GreenlightCommitteeIndex,
  v1GreenlightCommitteeStore,
  type CommitteeResource,
  type GroupResource,
  type CreateInvitationRequestRole,
  type InvitationResource,
  type MemberResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import { useAuthStore } from '@/shared/auth/authStore'
import {
  PmBadge,
  PmButton,
  PmDialog,
  PmField,
  PmInput,
  PmNotice,
  PmPageHeader,
  PmSelect,
  PmTable,
  useConfirm,
  useToast,
  type Column,
  type SelectOption,
} from '@/shared/design-system'
import { useCompanyStore } from '@/shared/company/companyStore'
import GroupsSection from './GroupsSection.vue'
import MemberCard from './MemberCard.vue'

type Role = CreateInvitationRequestRole
const ALL_ROLES: Role[] = ['owner', 'admin', 'member', 'external']

const { t, d } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
const router = useRouter()

const myRole = ref<Role | null>(null)
const members = ref<MemberResource[]>([])
const invitations = ref<InvitationResource[]>([])
// P3: the greenlight committee (prototype L1716–L1724): a chip on its members; owners and admins
// seat or unseat a member from the row's actions. Nothing else on the row moves.
const committee = ref<CommitteeResource | null>(null)
const seated = computed(() => new Set((committee.value?.members ?? []).map((m) => m.id)))
const seatable = computed(() => new Set((committee.value?.candidates ?? []).map((m) => m.id)))
const managesCommittee = computed(() => Boolean(committee.value?.can.manage))
// CH-008: the company's groups (owners and admins: all, managed in GroupsSection; a member: the
// groups they are in, shown as chips on their own row only, P5 = A).
const groups = ref<GroupResource[]>([])
function groupsOf(member: MemberResource): string[] {
  if (!manages.value && member.user.id !== auth.user?.id) return []
  return groups.value
    .filter((g) => g.people.some((p) => p.userId === member.user.id))
    .map((g) => g.name)
}
const failure = ref<string | null>(null)
const inviteOpen = ref(false)
const toast = useToast()
const confirm = useConfirm()
// PmTable is generic; the template uses it with members and invitations.
const Table = PmTable as Component
const busy = ref(false)
const invite = ref<{ email: string; name: string; role: Role }>({
  email: '',
  name: '',
  role: 'member',
})

// What the page offers follows the role matrix (P7 = A); the API is the authority.
const manages = computed(() => myRole.value === 'owner' || myRole.value === 'admin')
const grantable = computed<Role[]>(() =>
  myRole.value === 'owner'
    ? ALL_ROLES
    : myRole.value === 'admin'
      ? ALL_ROLES.filter((r) => r !== 'owner')
      : [],
)

function canChange(member: MemberResource): boolean {
  if (!manages.value || member.user.id === auth.user?.id) return false
  return myRole.value === 'owner' || member.role !== 'owner'
}

function fail(data: unknown, status: number): void {
  failure.value = t(errorMessageKey(data, status))
}

function roleOptions(current: Role): SelectOption[] {
  const roles = grantable.value.includes(current) ? grantable.value : [current, ...grantable.value]
  return roles.map((r) => ({ value: r, label: t(`roles.${r}`) }))
}

const memberColumns = computed<Column[]>(() => [
  { key: 'name', label: t('members.columns.name') },
  { key: 'email', label: t('members.columns.email') },
  { key: 'role', label: t('members.columns.role') },
  { key: 'status', label: t('members.columns.status') },
  ...(manages.value ? [{ key: 'actions', label: t('members.columns.actions') }] : []),
])

const invitationColumns = computed<Column[]>(() => [
  { key: 'email', label: t('members.invitations.columns.email') },
  { key: 'role', label: t('members.invitations.columns.role') },
  { key: 'expires', label: t('members.invitations.columns.expires') },
  { key: 'invitedBy', label: t('members.invitations.columns.invitedBy') },
  { key: 'actions', label: t('members.invitations.columns.actions') },
])

const myRoleTone = computed(() =>
  myRole.value === 'owner' ? 'red' : myRole.value === 'admin' ? 'info' : 'neutral',
)

async function load(): Promise<void> {
  const shown = await v1CompanyShow()
  if (shown.status !== 200) {
    await router.replace({ name: 'home' })
    return
  }
  myRole.value = shown.data.data.myRole as Role
  // Externals do not see the member list (P1-02 P7); the nav hides the link, this the page.
  if (myRole.value === 'external') {
    await router.replace({ name: 'home' })
    return
  }

  const listed = await v1CompanyMembersIndex({ limit: 100 })
  if (listed.status === 200) members.value = listed.data.data
  else fail(listed.data, listed.status)

  const seats = await v1GreenlightCommitteeIndex()
  committee.value = seats.status === 200 ? seats.data.data : null

  const grouped = await v1CompanyGroupsIndex()
  groups.value = grouped.status === 200 ? grouped.data.data : []

  if (manages.value) {
    const pending = await v1CompanyInvitationsIndex({ limit: 100 })
    if (pending.status === 200) invitations.value = pending.data.data
  }
}

async function run(
  action: () => Promise<{ status: number; data: unknown }>,
  ok: number[] = [200],
): Promise<boolean> {
  busy.value = true
  failure.value = null
  try {
    const result = await action()
    if (!ok.includes(result.status)) {
      fail(result.data, result.status)
      return false
    }
    await load()
    return true
  } finally {
    busy.value = false
  }
}

async function changeRole(member: MemberResource, role: Role): Promise<void> {
  if (role === member.role) return
  // C2: a change to or from owner asks first; other role changes are direct.
  if (role === 'owner' || member.role === 'owner') {
    const toOwner = role === 'owner'
    const ok = await confirm({
      title: t(
        toOwner ? 'members.actions.confirmOwnerToTitle' : 'members.actions.confirmOwnerFromTitle',
        {
          name: member.user.name,
        },
      ),
      message: toOwner
        ? t('members.actions.confirmOwnerTo')
        : t('members.actions.confirmOwnerFrom', {
            name: member.user.name,
            role: t(`roles.${role}`),
          }),
      confirmLabel: t(toOwner ? 'members.actions.makeOwner' : 'members.actions.changeRole'),
    })
    if (!ok) {
      await load()
      return
    }
  }
  if (!(await run(() => v1CompanyMembersUpdate(member.id, { role })))) await load()
}

async function disable(member: MemberResource): Promise<void> {
  const ok = await confirm({
    title: t('members.actions.confirmDisableTitle', { name: member.user.name }),
    message: t('members.actions.confirmDisable', { name: member.user.name }),
    confirmLabel: t('members.actions.disable'),
    danger: true,
  })
  if (!ok) return
  await run(() => v1CompanyMembersDisable(member.id))
}

async function seat(member: MemberResource, on: boolean): Promise<void> {
  const name = member.user.name
  const ok = on
    ? await run(() => v1GreenlightCommitteeStore({ userId: member.user.id }), [204])
    : await run(() => v1GreenlightCommitteeDestroy(member.user.id), [204])
  if (!ok) return
  if (member.user.id === auth.user?.id)
    toast.show(t(on ? 'greenlight.committeeTeam.addedMe' : 'greenlight.committeeTeam.removedMe'))
  else
    toast.show(
      t(on ? 'greenlight.committeeTeam.added' : 'greenlight.committeeTeam.removed', { name }),
    )
}

async function enable(member: MemberResource): Promise<void> {
  await run(() => v1CompanyMembersEnable(member.id))
}

async function sendInvite(): Promise<void> {
  const email = invite.value.email.trim()
  if (await run(() => v1CompanyInvitationsStore({ ...invite.value, email }), [201])) {
    toast.show(t('members.invite.sent', { email }))
    invite.value = { email: '', name: '', role: 'member' }
    inviteOpen.value = false
  }
}

async function resend(invitation: InvitationResource): Promise<void> {
  if (await run(() => v1CompanyInvitationsResend(invitation.id))) {
    toast.show(t('members.invite.sent', { email: invitation.email }))
  }
}

async function revoke(invitation: InvitationResource): Promise<void> {
  await run(() => v1CompanyInvitationsRevoke(invitation.id))
}

onMounted(async () => {
  // The shell loads the company list too; wait for it on a direct visit.
  if (!company.loaded) await company.load()
  if (!company.activeId) {
    await router.replace({ name: 'home' })
    return
  }
  await load()
})
</script>

<template>
  <div class="members">
    <!-- P8: the page is "Team" in the nav and the header; the company is in the sidebar. -->
    <PmPageHeader :title="t('shell.nav.team')">
      <template v-if="myRole" #badge>
        <PmBadge :tone="myRoleTone">{{ t(`roles.${myRole}`) }}</PmBadge>
      </template>
      <template v-if="manages" #actions>
        <PmButton variant="primary" :icon="Plus" data-test="invite-open" @click="inviteOpen = true">
          {{ t('members.invite.open') }}
        </PmButton>
      </template>
    </PmPageHeader>

    <PmNotice v-if="failure" tone="error" data-test="failure">{{ failure }}</PmNotice>

    <component
      :is="Table"
      :caption="t('members.title')"
      :columns="memberColumns"
      :rows="members"
      :row-key="(m: MemberResource) => m.id"
      :row-test="(m: MemberResource) => `member-${m.user.email}`"
    >
      <template #cell-name="{ row: m }">
        <span class="members__who">
          <MemberCard :member="m" />
          <span v-if="m.user.id === auth.user?.id" class="members__you">{{
            t('members.you')
          }}</span>
          <PmBadge v-if="seated.has(m.user.id)" tone="success" data-test="member-committee">{{
            t('greenlight.committeeTeam.chip')
          }}</PmBadge>
          <PmBadge v-for="g in groupsOf(m)" :key="g" tone="neutral" data-test="member-group">{{
            g
          }}</PmBadge>
        </span>
      </template>
      <template #cell-email="{ row: m }">
        <span class="members__email">{{ m.user.email }}</span>
      </template>
      <template #cell-role="{ row: m }">
        <PmSelect
          v-if="canChange(m)"
          :model-value="m.role"
          :options="roleOptions(m.role)"
          size="sm"
          :aria-label="t('members.columns.role') + ': ' + m.user.name"
          :disabled="busy"
          data-test="role-select"
          @update:model-value="(r: string) => changeRole(m, r as Role)"
        />
        <PmBadge v-else :tone="m.role === 'owner' ? 'red' : 'neutral'">{{
          t(`roles.${m.role}`)
        }}</PmBadge>
      </template>
      <template #cell-status="{ row: m }">
        <span class="members__status">
          <PmBadge :status="m.status === 'disabled' ? 'member.disabled' : 'member.active'" />
          <!-- P2-01 walk F8: Prodmee disabled the account itself; a marker only (no reason, no action). -->
          <PmBadge
            v-if="m.accountDisabled"
            status="member.accountDisabled"
            data-test="member-account-disabled"
          />
        </span>
      </template>
      <template #cell-actions="{ row: m }">
        <template v-if="canChange(m)">
          <PmButton
            v-if="m.status === 'active'"
            size="sm"
            variant="danger"
            :disabled="busy"
            data-test="disable"
            @click="disable(m)"
          >
            {{ t('members.actions.disable') }}
          </PmButton>
          <PmButton v-else size="sm" :disabled="busy" data-test="enable" @click="enable(m)">
            {{ t('members.actions.enable') }}
          </PmButton>
        </template>
        <!--
          CH-007 F8 (Pedram 2026-11-30): an owner or admin may seat or unseat themself; the rest of
          F3 stands (no role or disable control on your own row). C2 is the API's (409).
        -->
        <template v-if="managesCommittee">
          <PmButton
            v-if="seated.has(m.user.id)"
            size="sm"
            variant="ghost"
            class="members__committee"
            :aria-label="
              m.user.id === auth.user?.id
                ? t('greenlight.committeeTeam.removeMe')
                : t('greenlight.committeeTeam.removeOf', { name: m.user.name })
            "
            :disabled="busy"
            data-test="committee-remove"
            @click="seat(m, false)"
          >
            {{
              m.user.id === auth.user?.id
                ? t('greenlight.committeeTeam.removeMe')
                : t('greenlight.committeeTeam.remove')
            }}
          </PmButton>
          <PmButton
            v-else-if="seatable.has(m.user.id)"
            size="sm"
            variant="ghost"
            class="members__committee"
            :aria-label="
              m.user.id === auth.user?.id
                ? t('greenlight.committeeTeam.addMe')
                : t('greenlight.committeeTeam.addOf', { name: m.user.name })
            "
            :disabled="busy"
            data-test="committee-add"
            @click="seat(m, true)"
          >
            {{
              m.user.id === auth.user?.id
                ? t('greenlight.committeeTeam.addMe')
                : t('greenlight.committeeTeam.add')
            }}
          </PmButton>
        </template>
      </template>
    </component>

    <GroupsSection
      v-if="manages"
      :groups="groups"
      :members="members"
      @changed="(next: GroupResource[]) => (groups = next)"
    />

    <section v-if="manages" class="members__section" aria-labelledby="pending-title">
      <h2 id="pending-title" class="members__heading">{{ t('members.invitations.title') }}</h2>
      <p v-if="invitations.length === 0" class="members__none">
        {{ t('members.invitations.none') }}
      </p>
      <component
        :is="Table"
        v-else
        :caption="t('members.invitations.title')"
        :columns="invitationColumns"
        :rows="invitations"
        :row-key="(i: InvitationResource) => i.id"
        :row-test="(i: InvitationResource) => `invitation-${i.email}`"
      >
        <template #cell-email="{ row: i }">
          <span class="members__email">{{ i.email }}</span>
          <PmNotice
            v-if="!i.inviterAllowed"
            tone="warn"
            class="members__inviter"
            data-test="inviter-not-allowed"
          >
            {{ t('members.invitations.inviterNotAllowed') }}
          </PmNotice>
        </template>
        <template #cell-role="{ row: i }">
          <PmBadge>{{ t(`roles.${i.role}`) }}</PmBadge>
        </template>
        <template #cell-expires="{ row: i }">
          <PmBadge v-if="i.expired" status="invitation.expired" />
          <span v-else class="mono">{{ d(new Date(i.expiresAt)) }}</span>
          <span v-if="!i.lastSentAt" class="members__muted">{{
            t('members.invitations.notSent')
          }}</span>
        </template>
        <template #cell-invitedBy="{ row: i }">
          <span class="members__muted">{{ i.invitedBy?.name ?? '—' }}</span>
        </template>
        <template #cell-actions="{ row: i }">
          <span class="members__buttons">
            <PmButton
              v-if="grantable.includes(i.role)"
              size="sm"
              :disabled="busy"
              data-test="resend"
              @click="resend(i)"
            >
              {{ t('members.invitations.resend') }}
            </PmButton>
            <PmButton
              v-if="grantable.includes(i.role)"
              size="sm"
              variant="ghost"
              :disabled="busy"
              data-test="revoke"
              @click="revoke(i)"
            >
              {{ t('members.invitations.revoke') }}
            </PmButton>
          </span>
        </template>
      </component>
    </section>

    <PmDialog v-if="manages" v-model:open="inviteOpen" :title="t('members.invite.title')">
      <form
        id="invite-form"
        class="members__form"
        data-test="invite-form"
        @submit.prevent="sendInvite"
      >
        <PmField :label="t('members.invite.email')" required>
          <PmInput
            v-model="invite.email"
            type="email"
            autocomplete="off"
            data-test="invite-email"
          />
        </PmField>
        <PmField :label="t('members.invite.name')" required>
          <PmInput v-model="invite.name" maxlength="120" data-test="invite-name" />
        </PmField>
        <PmField :label="t('members.invite.role')">
          <PmSelect
            v-model="invite.role"
            :options="grantable.map((r) => ({ value: r, label: t(`roles.${r}`) }))"
            data-test="invite-role"
          />
        </PmField>
        <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
      </form>
      <template #footer>
        <PmButton @click="inviteOpen = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          form="invite-form"
          variant="primary"
          :loading="busy"
          data-test="invite-submit"
        >
          {{ t('members.invite.submit') }}
        </PmButton>
      </template>
    </PmDialog>
  </div>
</template>

<style scoped>
.members__committee {
  margin-left: var(--sp-2);
}
.members__status {
  display: inline-flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
}
.members {
  display: grid;
  gap: var(--sp-7);
}
.members__who {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.members__name {
  font-weight: var(--fw-semibold);
}
.members__you,
.members__muted {
  margin-left: var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-xs);
}
.members__email {
  color: var(--text2);
  overflow-wrap: anywhere;
}
.members__section {
  display: grid;
  gap: var(--sp-4);
}
/* CH-001 final polish 9: the H4 title (15/20, 600, text-primary), no longer red capitals. */
.members__heading {
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.members__none {
  color: var(--text2);
}
.members__inviter {
  margin-top: var(--sp-3);
}
.members__buttons {
  display: inline-flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
.members__form {
  display: grid;
  gap: var(--sp-6);
}
</style>
