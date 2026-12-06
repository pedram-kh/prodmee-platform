<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { v1AuthOptions } from '@/api/generated/prodmee'
import { PmButton, PmField, PmInput, PmNotice, PmSkeleton } from '@/shared/design-system'
import CenteredPage from '@/shared/layout/CenteredPage.vue'
import { AuthStepError, useAuthStore, type AuthError } from './authStore'

/*
 * P4 (P1 = A, Clearance Q3): a writer creates an account. Shown only while sign-up is open
 * (`signup.open`); otherwise a short notice and a link to Sign in. Email → code, your name and pen
 * name → signed in → My content. No account exists before the code is accepted. Staging shows the
 * sign-in page's "Staging" notice (Pedram's change to P1: the staging code works here too).
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const router = useRouter()

const open = ref<boolean | null>(null)
const staging = ref(false)
const step = ref<'email' | 'code'>('email')
const email = ref('')
const code = ref('')
const name = ref('')
const penName = ref('')
const error = ref<AuthError | null>(null)
const busy = ref(false)
const codeInput = ref<InstanceType<typeof PmInput> | null>(null)

onMounted(async () => {
  try {
    const response = await v1AuthOptions()
    open.value = response.status === 200 && response.data.data.signup === true
    staging.value = response.status === 200 && response.data.data.fixedCode
  } catch {
    open.value = false
  }
})

const lang = () => (locale.value === 'es' ? 'es' : 'en') as 'en' | 'es'
const kind = (e: unknown): AuthError => (e instanceof AuthStepError ? e.kind : 'generic')

async function sendCode(): Promise<void> {
  error.value = null
  busy.value = true
  try {
    await auth.requestSignupCode(email.value.trim(), lang())
    step.value = 'code'
    code.value = ''
    await nextTick()
    ;(codeInput.value?.$el as HTMLInputElement | undefined)?.focus()
  } catch (e) {
    error.value = kind(e)
    if (error.value === 'closed') open.value = false
  } finally {
    busy.value = false
  }
}

async function create(): Promise<void> {
  error.value = null
  busy.value = true
  try {
    await auth.completeSignup({
      email: email.value.trim(),
      code: code.value.replace(/\s+/g, ''),
      name: name.value.trim(),
      penName: penName.value.trim(),
      locale: lang(),
    })
    await router.replace('/write')
  } catch (e) {
    error.value = kind(e)
    if (error.value === 'closed') open.value = false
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
  <CenteredPage :title="t('auth.signup.title')">
    <PmSkeleton v-if="open === null" :lines="2" />
    <template v-else-if="!open">
      <PmNotice tone="info" data-test="signup-closed">{{ t('auth.signup.closed') }}</PmNotice>
      <PmButton :to="{ name: 'login' }" data-test="signup-to-login">{{
        t('auth.signup.signIn')
      }}</PmButton>
    </template>
    <template v-else>
      <PmNotice v-if="staging" tone="info" data-test="staging-marker">
        <strong>{{ t('auth.login.staging.title') }}</strong>
        {{ t('auth.login.staging.body') }}
      </PmNotice>
      <p v-if="step === 'email'" class="signup__intro">{{ t('auth.signup.intro') }}</p>
      <form
        v-if="step === 'email'"
        class="signup__form"
        data-test="signup-email-step"
        novalidate
        @submit.prevent="sendCode"
      >
        <PmField :label="t('auth.login.email.label')">
          <PmInput
            v-model="email"
            data-test="signup-email"
            type="email"
            autocomplete="email"
            inputmode="email"
            required
          />
        </PmField>
        <PmButton
          type="submit"
          variant="primary"
          data-test="signup-send-code"
          :loading="busy"
          :disabled="email.trim() === ''"
        >
          {{ t('auth.login.email.submit') }}
        </PmButton>
      </form>
      <form
        v-else
        class="signup__form"
        data-test="signup-code-step"
        novalidate
        @submit.prevent="create"
      >
        <p class="signup__hint" data-test="signup-code-hint">
          {{ t('auth.signup.codeHint', { email }) }}
        </p>
        <PmField :label="t('auth.login.code.label')">
          <PmInput
            ref="codeInput"
            v-model="code"
            class="signup__code mono"
            data-test="signup-code"
            inputmode="numeric"
            autocomplete="one-time-code"
            maxlength="7"
            required
          />
        </PmField>
        <PmField :label="t('auth.signup.name')">
          <PmInput
            v-model="name"
            data-test="signup-name"
            autocomplete="name"
            maxlength="120"
            required
          />
        </PmField>
        <PmField :label="t('writer.fields.penName')" :hint="t('writer.fields.penNameHint')">
          <PmInput v-model="penName" data-test="signup-pen-name" maxlength="80" required />
        </PmField>
        <PmButton
          type="submit"
          variant="primary"
          data-test="signup-create"
          :loading="busy"
          :disabled="
            code.replace(/\s+/g, '').length !== 6 || name.trim() === '' || penName.trim() === ''
          "
        >
          {{ t('auth.signup.create') }}
        </PmButton>
        <div class="signup__links">
          <PmButton variant="ghost" size="sm" data-test="signup-change-email" @click="changeEmail">
            {{ t('auth.login.code.changeEmail') }}
          </PmButton>
          <PmButton
            variant="ghost"
            size="sm"
            data-test="signup-resend"
            :disabled="busy"
            @click="sendCode"
          >
            {{ t('auth.login.code.resend') }}
          </PmButton>
        </div>
      </form>
      <PmNotice v-if="error" tone="error" role="alert" data-test="signup-error">
        {{ t(`auth.signup.errors.${error}`) }}
      </PmNotice>
      <p class="signup__login">
        <RouterLink to="/login" data-test="signup-login-link">{{
          t('auth.signup.haveAccount')
        }}</RouterLink>
      </p>
    </template>
  </CenteredPage>
</template>

<style scoped>
.signup__form {
  display: grid;
  gap: var(--sp-6);
}
.signup__intro,
.signup__hint {
  margin: 0;
  color: var(--text2);
}
.signup__code {
  letter-spacing: var(--ls-wide);
}
.signup__links {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
.signup__login {
  margin: 0;
  text-align: center;
}
</style>
