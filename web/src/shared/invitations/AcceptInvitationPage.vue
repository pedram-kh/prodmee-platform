<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { v1InvitationsAccept, v1InvitationsLookup } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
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
  <main class="accept">
    <p v-if="state === 'loading'">{{ t('invitation.accept.loading') }}</p>

    <template v-else-if="state === 'ready' && offer">
      <h1>{{ t('invitation.accept.title', { company: offer.company }) }}</h1>
      <p data-test="offer">
        {{
          t('invitation.accept.body', {
            inviter: offer.inviter,
            company: offer.company,
            role: t(`roles.${offer.role}`),
          })
        }}
      </p>
      <button type="button" :disabled="busy" data-test="accept" @click="accept">
        {{ t('invitation.accept.submit') }}
      </button>
    </template>

    <template v-else>
      <p role="alert" :data-test="`state-${state}`">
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
      </p>
      <button v-if="state === 'wrongEmail'" type="button" data-test="sign-out" @click="signOut">
        {{ t('invitation.accept.signOut') }}
      </button>
    </template>
  </main>
</template>

<style scoped>
/* Plain placeholder styling; the design system arrives in P1-03. */
.accept {
  max-width: 32rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  font-family: system-ui, sans-serif;
  color: #1a1a1a;
}
button {
  padding: 0.6rem 0.9rem;
  border: 1px solid #1a1a1a;
  border-radius: 6px;
  background: #1a1a1a;
  color: #fff;
  cursor: pointer;
  font: inherit;
}
button:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
