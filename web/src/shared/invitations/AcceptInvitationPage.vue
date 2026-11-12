<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { v1InvitationsAccept, v1InvitationsLookup } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmNotice, PmSpinner } from '@/shared/design-system'
import CenteredPage from '@/shared/layout/CenteredPage.vue'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'

// The invitation token travels in the address only until this page reads it: it moves to
// sessionStorage and leaves the address bar (and the page sends no referrer, ruling C2).
const TOKEN_KEY = 'prodmee.invitation'

type State = 'loading' | 'ready' | 'invalid' | 'wrongEmail' | 'memberDisabled' | 'error'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const company = useCompanyStore()

const state = ref<State>('loading')
const offer = ref<{ company: string; role: string; inviter: string } | null>(null)
const busy = ref(false)

function session(): Storage | null {
  try {
    return globalThis.sessionStorage ?? null
  } catch {
    return null
  }
}

function takeToken(): string | null {
  const fromUrl = route.query.token
  if (typeof fromUrl === 'string' && fromUrl !== '') {
    session()?.setItem(TOKEN_KEY, fromUrl)
  }
  return session()?.getItem(TOKEN_KEY) ?? null
}

function stateFor(status: number, data: unknown): State {
  if (status === 404) return 'invalid'
  if (status === 403 && errorCode(data) === 'invitation_email_mismatch') return 'wrongEmail'
  if (status === 409 && errorCode(data) === 'member_disabled') return 'memberDisabled'
  return 'error'
}

onMounted(async () => {
  const token = takeToken()
  if (route.query.token !== undefined) {
    await router.replace({ name: 'accept-invitation' })
  }
  if (!token) {
    state.value = 'invalid'
    return
  }
  const found = await v1InvitationsLookup({ token })
  if (found.status !== 200) {
    state.value = stateFor(found.status, found.data)
    return
  }
  offer.value = {
    company: found.data.data.company.name,
    role: found.data.data.role,
    inviter: found.data.data.invitedBy.name,
  }
  state.value = 'ready'
})

async function accept(): Promise<void> {
  const token = session()?.getItem(TOKEN_KEY)
  if (!token) {
    state.value = 'invalid'
    return
  }
  busy.value = true
  try {
    const accepted = await v1InvitationsAccept({ token })
    if (accepted.status !== 200) {
      state.value = stateFor(accepted.status, accepted.data)
      return
    }
    session()?.removeItem(TOKEN_KEY)
    company.select(accepted.data.data.company.id)
    await router.replace({ name: 'home' })
  } finally {
    busy.value = false
  }
}

async function signOut(): Promise<void> {
  await auth.logout()
  company.reset()
  await router.replace({ name: 'login', query: { redirect: '/invitations/accept' } })
}
</script>

<template>
  <CenteredPage
    :title="
      state === 'ready' && offer
        ? t('invitation.accept.title', { company: offer.company })
        : t('invitation.accept.heading')
    "
    :status-link="false"
  >
    <PmSpinner v-if="state === 'loading'" :label="t('invitation.accept.loading')" />

    <template v-else-if="state === 'ready' && offer">
      <p class="accept__offer" data-test="offer">
        {{
          t('invitation.accept.body', {
            inviter: offer.inviter,
            company: offer.company,
            role: t(`roles.${offer.role}`),
          })
        }}
      </p>
      <PmButton variant="primary" :loading="busy" data-test="accept" @click="accept">
        {{ t('invitation.accept.submit') }}
      </PmButton>
    </template>

    <template v-else>
      <PmNotice tone="error" :data-test="`state-${state}`">
        {{
          t(
            state === 'wrongEmail'
              ? 'invitation.accept.wrongEmail'
              : state === 'memberDisabled'
                ? 'invitation.accept.memberDisabled'
                : state === 'invalid'
                  ? 'invitation.accept.invalid'
                  : 'errors.generic',
          )
        }}
      </PmNotice>
      <PmButton v-if="state === 'wrongEmail'" data-test="sign-out" @click="signOut">
        {{ t('invitation.accept.signOut') }}
      </PmButton>
    </template>
  </CenteredPage>
</template>

<style scoped>
.accept__offer {
  color: var(--text2);
}
</style>
