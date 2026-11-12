<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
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
  type CreateInvitationRequestRole,
  type InvitationResource,
  type MemberResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'

type Role = CreateInvitationRequestRole
const ALL_ROLES: Role[] = ['owner', 'admin', 'member', 'external']

const { t, d } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
const router = useRouter()

const myRole = ref<Role | null>(null)
const companyName = ref('')
const members = ref<MemberResource[]>([])
const invitations = ref<InvitationResource[]>([])
const message = ref<string | null>(null)
const failure = ref<string | null>(null)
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
  message.value = null
}

async function load(): Promise<void> {
  const shown = await v1CompanyShow()
  if (shown.status !== 200) {
    await router.replace({ name: 'home' })
    return
  }
  myRole.value = shown.data.data.myRole as Role
  companyName.value = shown.data.data.name

  const listed = await v1CompanyMembersIndex({ limit: 100 })
  if (listed.status === 200) members.value = listed.data.data
  else fail(listed.data, listed.status)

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
  if (!(await run(() => v1CompanyMembersUpdate(member.id, { role })))) await load()
}

async function disable(member: MemberResource): Promise<void> {
  if (!window.confirm(t('members.actions.confirmDisable', { name: member.user.name }))) return
  await run(() => v1CompanyMembersDisable(member.id))
}

async function enable(member: MemberResource): Promise<void> {
  await run(() => v1CompanyMembersEnable(member.id))
}

async function sendInvite(): Promise<void> {
  const email = invite.value.email.trim()
  if (await run(() => v1CompanyInvitationsStore({ ...invite.value, email }), [201])) {
    message.value = t('members.invite.sent', { email })
    invite.value = { email: '', name: '', role: 'member' }
  }
}

async function resend(invitation: InvitationResource): Promise<void> {
  if (await run(() => v1CompanyInvitationsResend(invitation.id))) {
    message.value = t('members.invite.sent', { email: invitation.email })
  }
}

async function revoke(invitation: InvitationResource): Promise<void> {
  await run(() => v1CompanyInvitationsRevoke(invitation.id))
}

onMounted(async () => {
  if (!company.activeId) {
    await router.replace({ name: 'home' })
    return
  }
  await load()
})
</script>

<template>
  <main class="members">
    <RouterLink to="/">{{ t('members.back') }}</RouterLink>
    <h1 data-test="title">{{ t('members.title') }} · {{ companyName }}</h1>

    <p v-if="message" role="status" class="members__ok" data-test="message">{{ message }}</p>
    <p v-if="failure" role="alert" class="members__error" data-test="failure">{{ failure }}</p>

    <div class="members__table">
      <table>
        <thead>
          <tr>
            <th>{{ t('members.columns.name') }}</th>
            <th>{{ t('members.columns.email') }}</th>
            <th>{{ t('members.columns.role') }}</th>
            <th>{{ t('members.columns.status') }}</th>
            <th v-if="manages">{{ t('members.columns.actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in members" :key="m.id" :data-test="`member-${m.user.email}`">
            <td :data-label="t('members.columns.name')">
              {{ m.user.name }}
              <span v-if="m.user.id === auth.user?.id">{{ t('members.you') }}</span>
            </td>
            <td :data-label="t('members.columns.email')">{{ m.user.email }}</td>
            <td :data-label="t('members.columns.role')">
              <select
                v-if="canChange(m)"
                :value="m.role"
                :disabled="busy"
                :aria-label="t('members.columns.role')"
                data-test="role-select"
                @change="changeRole(m, ($event.target as HTMLSelectElement).value as Role)"
              >
                <option
                  v-for="r in grantable.includes(m.role) ? grantable : [m.role, ...grantable]"
                  :key="r"
                  :value="r"
                >
                  {{ t(`roles.${r}`) }}
                </option>
              </select>
              <span v-else>{{ t(`roles.${m.role}`) }}</span>
            </td>
            <td :data-label="t('members.columns.status')">
              {{ t(`members.status.${m.status === 'disabled' ? 'disabled' : 'active'}`) }}
            </td>
            <td v-if="manages" :data-label="t('members.columns.actions')">
              <template v-if="canChange(m)">
                <button
                  v-if="m.status === 'active'"
                  type="button"
                  :disabled="busy"
                  data-test="disable"
                  @click="disable(m)"
                >
                  {{ t('members.actions.disable') }}
                </button>
                <button v-else type="button" :disabled="busy" data-test="enable" @click="enable(m)">
                  {{ t('members.actions.enable') }}
                </button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <template v-if="manages">
      <section class="members__section">
        <h2>{{ t('members.invite.title') }}</h2>
        <form class="members__invite" data-test="invite-form" @submit.prevent="sendInvite">
          <label>
            {{ t('members.invite.email') }}
            <input
              v-model="invite.email"
              type="email"
              required
              autocomplete="off"
              data-test="invite-email"
            />
          </label>
          <label>
            {{ t('members.invite.name') }}
            <input
              v-model="invite.name"
              type="text"
              required
              maxlength="120"
              data-test="invite-name"
            />
          </label>
          <label>
            {{ t('members.invite.role') }}
            <select v-model="invite.role" data-test="invite-role">
              <option v-for="r in grantable" :key="r" :value="r">{{ t(`roles.${r}`) }}</option>
            </select>
          </label>
          <button type="submit" :disabled="busy" data-test="invite-submit">
            {{ t('members.invite.submit') }}
          </button>
        </form>
      </section>

      <section class="members__section">
        <h2>{{ t('members.invitations.title') }}</h2>
        <p v-if="invitations.length === 0">{{ t('members.invitations.none') }}</p>
        <ul v-else class="members__invitations">
          <li v-for="i in invitations" :key="i.id" :data-test="`invitation-${i.email}`">
            <strong>{{ i.email }}</strong> · {{ t(`roles.${i.role}`) }} ·
            <span v-if="i.expired">{{ t('members.invitations.expired') }}</span>
            <span v-else>{{
              t('members.invitations.expires', { date: d(new Date(i.expiresAt)) })
            }}</span>
            <span v-if="i.invitedBy">
              · {{ t('members.invitations.invitedBy', { name: i.invitedBy.name }) }}</span
            >
            <span v-if="!i.lastSentAt"> · {{ t('members.invitations.notSent') }}</span>
            <p v-if="!i.inviterAllowed" class="members__warning" data-test="inviter-not-allowed">
              {{ t('members.invitations.inviterNotAllowed') }}
            </p>
            <span class="members__buttons">
              <button
                v-if="grantable.includes(i.role)"
                type="button"
                :disabled="busy"
                data-test="resend"
                @click="resend(i)"
              >
                {{ t('members.invitations.resend') }}
              </button>
              <button
                v-if="grantable.includes(i.role)"
                type="button"
                :disabled="busy"
                data-test="revoke"
                @click="revoke(i)"
              >
                {{ t('members.invitations.revoke') }}
              </button>
            </span>
          </li>
        </ul>
      </section>
    </template>
  </main>
</template>

<style scoped>
/* Plain placeholder styling; the design system arrives in P1-03. */
.members {
  max-width: 56rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  font-family: system-ui, sans-serif;
  color: #1a1a1a;
}
.members__table {
  overflow-x: auto;
}
table {
  border-collapse: collapse;
  width: 100%;
}
th,
td {
  text-align: left;
  padding: 0.5rem;
  border-bottom: 1px solid #ddd;
  vertical-align: top;
}
.members__section {
  margin-top: 2rem;
}
.members__invite {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  align-items: flex-end;
}
.members__invite label {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}
.members__invitations {
  padding-left: 1rem;
}
.members__invitations li {
  margin-bottom: 0.75rem;
}
.members__buttons {
  display: inline-flex;
  gap: 0.5rem;
  margin-left: 0.5rem;
}
.members__ok {
  color: #166534;
}
.members__error,
.members__warning {
  color: #b42318;
}
/* Phone width: each member becomes a labelled block instead of a wide table row. */
@media (max-width: 640px) {
  table,
  tbody,
  tr,
  td {
    display: block;
  }
  thead {
    display: none;
  }
  tr {
    border-bottom: 1px solid #ddd;
    padding: 0.5rem 0;
  }
  td {
    border: 0;
    padding: 0.25rem 0;
  }
  td::before {
    content: attr(data-label);
    display: block;
    font-size: 0.8rem;
    color: #555;
  }
}
input,
select {
  padding: 0.4rem;
  font: inherit;
}
button {
  padding: 0.4rem 0.7rem;
  border: 1px solid #1a1a1a;
  border-radius: 6px;
  background: #fff;
  cursor: pointer;
  font: inherit;
}
button:focus-visible,
a:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
