<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import LocaleSwitch from '@/shared/LocaleSwitch.vue'
import { AuthStepError, useAuthStore, type AuthError } from './authStore'

const { t } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const step = ref<'email' | 'code'>('email')
const email = ref('')
const code = ref('')
const error = ref<AuthError | null>(null)
const busy = ref(false)
const codeInput = ref<HTMLInputElement | null>(null)

function errorKind(e: unknown): AuthError {
  return e instanceof AuthStepError ? e.kind : 'generic'
}

async function sendCode(): Promise<void> {
  error.value = null
  busy.value = true
  try {
    await auth.requestCode(email.value.trim())
    step.value = 'code'
    code.value = ''
    await nextTick()
    codeInput.value?.focus()
  } catch (e) {
    error.value = errorKind(e)
  } finally {
    busy.value = false
  }
}

async function signIn(): Promise<void> {
  error.value = null
  busy.value = true
  try {
    await auth.login(email.value.trim(), code.value.replace(/\s+/g, ''))
    const target = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    await router.replace(target.startsWith('/') && !target.startsWith('//') ? target : '/')
  } catch (e) {
    error.value = errorKind(e)
  } finally {
    busy.value = false
  }
}

function changeEmail(): void {
  step.value = 'email'
  error.value = null
}
</script>

<template>
  <main class="login">
    <header class="login__header">
      <p class="login__brand">
        {{ t('app.name') }}
      </p>
      <LocaleSwitch />
    </header>

    <h1>{{ t('auth.login.title') }}</h1>

    <form v-if="step === 'email'" data-test="email-step" novalidate @submit.prevent="sendCode">
      <label for="login-email">{{ t('auth.login.email.label') }}</label>
      <input
        id="login-email"
        v-model="email"
        data-test="email"
        type="email"
        autocomplete="email"
        inputmode="email"
        required
      />
      <button type="submit" data-test="send-code" :disabled="busy || email.trim() === ''">
        {{ t('auth.login.email.submit') }}
      </button>
    </form>

    <form v-else data-test="code-step" novalidate @submit.prevent="signIn">
      <p class="login__hint" data-test="code-hint">
        {{ t('auth.login.code.hint', { email }) }}
      </p>
      <label for="login-code">{{ t('auth.login.code.label') }}</label>
      <input
        id="login-code"
        ref="codeInput"
        v-model="code"
        data-test="code"
        type="text"
        inputmode="numeric"
        autocomplete="one-time-code"
        maxlength="7"
        required
      />
      <button
        type="submit"
        data-test="sign-in"
        :disabled="busy || code.replace(/\s+/g, '').length !== 6"
      >
        {{ t('auth.login.code.submit') }}
      </button>
      <div class="login__links">
        <button type="button" data-test="change-email" @click="changeEmail">
          {{ t('auth.login.code.changeEmail') }}
        </button>
        <button type="button" data-test="resend" :disabled="busy" @click="sendCode">
          {{ t('auth.login.code.resend') }}
        </button>
      </div>
    </form>

    <p v-if="error" class="login__error" role="alert" data-test="error">
      {{ t(`auth.login.errors.${error}`) }}
    </p>

    <p class="login__footer">
      <RouterLink to="/status">
        {{ t('home.statusLink') }}
      </RouterLink>
    </p>
  </main>
</template>

<style scoped>
/* Plain placeholder styling; the design system arrives in P1-03. */
.login {
  max-width: 26rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  font-family: system-ui, sans-serif;
  color: #1a1a1a;
}
.login__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.login__brand {
  font-weight: 700;
}
form {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}
label {
  font-weight: 600;
}
input {
  padding: 0.6rem;
  border: 1px solid #888;
  border-radius: 6px;
  font: inherit;
}
#login-code {
  letter-spacing: 0.3em;
  font-size: 1.3rem;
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
button:disabled {
  opacity: 0.5;
  cursor: default;
}
.login__links {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}
.login__links button {
  background: #fff;
  color: #1a1a1a;
  border-color: #888;
}
.login__hint {
  color: #444;
}
.login__error {
  color: #b3261e;
  font-weight: 600;
}
.login__footer {
  margin-top: 2rem;
  font-size: 0.9rem;
}
button:focus-visible,
input:focus-visible,
a:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
