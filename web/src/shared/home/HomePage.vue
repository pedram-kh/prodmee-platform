<script setup lang="ts">
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import LocaleSwitch from '@/shared/LocaleSwitch.vue'
import { useAuthStore } from '@/shared/auth/authStore'
import { isAppLocale } from '@/i18n/locale'
import type { AppLocale } from '@/i18n'

const { t, locale } = useI18n()
const auth = useAuthStore()
const router = useRouter()

// The interface follows the language saved on the account.
onMounted(() => {
  const saved = auth.user?.locale
  if (saved && isAppLocale(saved)) {
    locale.value = saved
  }
})

async function saveLocale(next: AppLocale): Promise<void> {
  await auth.updateMe({ locale: next })
}

async function signOut(): Promise<void> {
  await auth.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <main class="home">
    <header class="home__header">
      <p class="home__brand">
        {{ t('app.name') }}
      </p>
      <LocaleSwitch @change="saveLocale" />
    </header>

    <h1 data-test="greeting">
      {{ t('home.greeting', { name: auth.user?.name ?? '' }) }}
    </h1>

    <div class="home__actions">
      <button type="button" data-test="sign-out" @click="signOut">
        {{ t('home.signOut') }}
      </button>
      <RouterLink to="/status">
        {{ t('home.statusLink') }}
      </RouterLink>
    </div>
  </main>
</template>

<style scoped>
/* Plain placeholder styling; the design system arrives in P1-03. */
.home {
  max-width: 40rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  font-family: system-ui, sans-serif;
  color: #1a1a1a;
}
.home__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.home__brand {
  font-weight: 700;
}
.home__actions {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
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
button:focus-visible,
a:focus-visible {
  outline: 3px solid #1a5fb4;
  outline-offset: 2px;
}
</style>
