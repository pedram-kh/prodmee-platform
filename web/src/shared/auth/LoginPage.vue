<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { v1AuthOptions } from '@/api/generated/prodmee'
import { PmButton, PmField, PmInput, PmNotice } from '@/shared/design-system'
import CenteredPage from '@/shared/layout/CenteredPage.vue'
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
const codeInput = ref<InstanceType<typeof PmInput> | null>(null)
// CH-005 (R4g): staging accepts a fixed code in place of the emailed one; the page says so.
const staging = ref(false)
// P4: "New writer? Create an account" only while sign-up is open (`signup.open`).
const signupOpen = ref(false)

onMounted(async () => {
  try {
    const response = await v1AuthOptions()
    staging.value = response.status === 200 && response.data.data.fixedCode
    signupOpen.value = response.status === 200 && response.data.data.signup === true
  } catch {
    staging.value = false
  }
})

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
    ;(codeInput.value?.$el as HTMLInputElement | undefined)?.focus()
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
  <CenteredPage :title="t('auth.login.title')">
    <PmNotice v-if="staging" tone="info" data-test="staging-marker">
      <strong>{{ t('auth.login.staging.title') }}</strong>
      {{ t('auth.login.staging.body') }}
    </PmNotice>
    <form
      v-if="step === 'email'"
      class="login__form"
      data-test="email-step"
      novalidate
      @submit.prevent="sendCode"
    >
      <PmField :label="t('auth.login.email.label')">
        <PmInput
          v-model="email"
          data-test="email"
          type="email"
          autocomplete="email"
          inputmode="email"
          required
        />
      </PmField>
      <PmButton
        type="submit"
        variant="primary"
        data-test="send-code"
        :loading="busy"
        :disabled="email.trim() === ''"
      >
        {{ t('auth.login.email.submit') }}
      </PmButton>
    </form>

    <form v-else class="login__form" data-test="code-step" novalidate @submit.prevent="signIn">
      <p class="login__hint" data-test="code-hint">
        {{ t('auth.login.code.hint', { email }) }}
      </p>
      <PmField :label="t('auth.login.code.label')">
        <PmInput
          ref="codeInput"
          v-model="code"
          class="login__code mono"
          data-test="code"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="7"
          required
        />
      </PmField>
      <PmButton
        type="submit"
        variant="primary"
        data-test="sign-in"
        :loading="busy"
        :disabled="code.replace(/\s+/g, '').length !== 6"
      >
        {{ t('auth.login.code.submit') }}
      </PmButton>
      <div class="login__links">
        <PmButton variant="ghost" size="sm" data-test="change-email" @click="changeEmail">
          {{ t('auth.login.code.changeEmail') }}
        </PmButton>
        <PmButton variant="ghost" size="sm" data-test="resend" :disabled="busy" @click="sendCode">
          {{ t('auth.login.code.resend') }}
        </PmButton>
      </div>
    </form>

    <PmNotice v-if="error" tone="error" data-test="error">
      {{ t(`auth.login.errors.${error}`) }}
    </PmNotice>
    <p v-if="signupOpen" class="login__signup">
      <RouterLink to="/signup" data-test="signup-link">{{ t('auth.login.signupLink') }}</RouterLink>
    </p>
  </CenteredPage>
</template>

<style scoped>
.login__form {
  display: grid;
  gap: var(--sp-6);
}
.login__hint {
  color: var(--text2);
}
.login__code {
  letter-spacing: var(--ls-wide);
}
.login__signup {
  margin: 0;
  text-align: center;
}
.login__links {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
</style>
