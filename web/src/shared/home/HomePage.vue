<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import LocaleSwitch from '@/shared/LocaleSwitch.vue'
import { useAuthStore } from '@/shared/auth/authStore'
import CompanySwitcher from '@/shared/company/CompanySwitcher.vue'
import { useCompanyStore } from '@/shared/company/companyStore'
import type { AppLocale } from '@/i18n'

const { t } = useI18n()
const auth = useAuthStore()
const company = useCompanyStore()
const router = useRouter()

// Externals do not see the member list (P7 = A); the API decides, the link only follows it.
const showMembers = computed(() => company.active !== null && company.active.role !== 'external')

// The account's saved language is applied app-wide by App.vue.
onMounted(async () => {
  await company.load()
})

async function saveLocale(next: AppLocale): Promise<void> {
  await auth.updateMe({ locale: next })
}

async function signOut(): Promise<void> {
  await auth.logout()
  company.reset()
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

    <p v-if="company.lost" class="home__notice" role="status" data-test="company-lost">
      {{ t('company.lost') }}
    </p>

    <CompanySwitcher v-if="company.companies.length > 0" />

    <section v-else-if="company.loaded" class="home__none" data-test="no-company">
      <h2>{{ t('company.none.title') }}</h2>
      <p>{{ t('company.none.body') }}</p>
    </section>

    <div class="home__actions">
      <button type="button" data-test="sign-out" @click="signOut">
        {{ t('home.signOut') }}
      </button>
      <RouterLink v-if="showMembers" to="/members" data-test="members-link">
        {{ t('home.membersLink') }}
      </RouterLink>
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
.home__notice {
  padding: 0.6rem 0.8rem;
  border: 1px solid #b45309;
  border-radius: 6px;
  background: #fffbeb;
}
.home__none {
  margin: 1rem 0;
}
.home__actions {
  margin-top: 1.5rem;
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
