<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import logo from '@/assets/prodmee-mark.png'
import LocaleSwitch from '@/shared/LocaleSwitch.vue'

/*
 * Full-page layout outside the shell (login, accept invitation, status): the door gate's logo and
 * tagline (prototype 5029-5034; C1: "One platform · three doors", the same login serves every
 * door) above the EP app's login box (a card with a 3px red top bar).
 */
withDefaults(defineProps<{ title: string; statusLink?: boolean }>(), { statusLink: true })
const emit = defineEmits<{ locale: [locale: string] }>()
const { t } = useI18n()
</script>

<template>
  <div class="centered">
    <main class="centered__main">
      <div class="centered__brand">
        <img :src="logo" :alt="t('shell.logo')" class="centered__logo" />
        <p class="centered__tagline" data-test="tagline">{{ t('login.tagline') }}</p>
      </div>
      <section class="centered__card" :aria-labelledby="'centered-title'">
        <h1 id="centered-title" class="centered__title">{{ title }}</h1>
        <slot />
      </section>
      <div class="centered__below">
        <LocaleSwitch @change="(l) => emit('locale', l)" />
        <RouterLink v-if="statusLink" to="/status" class="centered__status mono">{{
          t('home.statusLink')
        }}</RouterLink>
      </div>
    </main>
  </div>
</template>

<style scoped>
.centered {
  display: grid;
  min-height: 100vh;
  place-items: center;
  padding: var(--sp-7) var(--page-gutter-phone);
  background: var(--bg);
}
.centered__main {
  display: grid;
  gap: var(--sp-7);
  width: min(100%, var(--login-w));
}
.centered__brand {
  display: grid;
  justify-items: center;
  gap: var(--sp-4);
}
.centered__logo {
  height: var(--sp-8);
}
.centered__tagline {
  color: var(--text3);
  font-size: var(--fs-xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
/* CH-001 part 4: a centred card, the form 360 wide at most, Prodmee's logo above. */
.centered__card {
  display: grid;
  gap: var(--sp-6);
  padding: var(--sp-8) var(--sp-7);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.centered__title {
  font-size: var(--fs-xl);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.centered__below {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--sp-4);
}
.centered__status {
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
</style>
