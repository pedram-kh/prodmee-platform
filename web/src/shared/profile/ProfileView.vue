<script setup lang="ts">
import { computed } from 'vue'
import { ExternalLink } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import type { ProfileResource } from '@/api/generated/prodmee'
import { PmAvatar, PmBadge, PmCard, PmIcon } from '@/shared/design-system'
import { displayName } from './displayNames'

/*
 * A profile, read-only (P1-04, D8; prototype My profile view, lines 5594-5659): the hero card with
 * the photo and the derived subline "roles · cities · languages", availability, links, about,
 * selected credits and specialties. Shared by My profile and the other people's profile pages.
 */
const props = defineProps<{ profile: ProfileResource; own?: boolean }>()
const { t, locale } = useI18n()

const LINK_LABELS = {
  imdb: 'IMDb',
  linkedin: 'LinkedIn',
  instagram: 'Instagram',
  facebook: 'Facebook',
  vimeo: 'Vimeo',
  website: 'Web',
} as const

const subline = computed(() =>
  [
    props.profile.roles.join(', '),
    props.profile.locations
      .map((l) => l.city ?? displayName('region', l.country, locale.value))
      .join(', '),
    props.profile.languages.map((code) => displayName('language', code, locale.value)).join(', '),
  ]
    .filter((part) => part !== '')
    .join(' · '),
)
const links = computed(() =>
  (Object.keys(LINK_LABELS) as (keyof typeof LINK_LABELS)[]).flatMap((key) => {
    const url = props.profile.links[key]
    return url ? [{ key, label: LINK_LABELS[key], url }] : []
  }),
)
</script>

<template>
  <div class="profile" data-test="profile-view">
    <PmCard :padded="false" class="profile__hero">
      <div class="profile__band" aria-hidden="true" />
      <div class="profile__identity">
        <PmAvatar
          :name="profile.displayName"
          :src="profile.photo?.lg"
          size="xl"
          class="profile__avatar"
        />
        <h2 class="profile__name" data-test="profile-name">{{ profile.displayName }}</h2>
        <p v-if="profile.headline" class="profile__headline">{{ profile.headline }}</p>
        <p v-if="subline" class="profile__subline" data-test="profile-subline">{{ subline }}</p>
        <div class="profile__chips">
          <PmBadge v-if="profile.availability" tone="ok" dot>{{ profile.availability }}</PmBadge>
          <PmBadge v-if="own" tone="neutral" data-test="profile-visibility">{{
            t(`profile.visibility.${profile.visibility === 'public' ? 'public' : 'private'}`)
          }}</PmBadge>
        </div>
        <ul v-if="links.length > 0" class="profile__links">
          <li v-for="link in links" :key="link.key">
            <a :href="link.url" target="_blank" rel="noopener noreferrer" class="profile__link"
              >{{ link.label }} <PmIcon :icon="ExternalLink" size="sm"
            /></a>
          </li>
        </ul>
      </div>
    </PmCard>

    <PmCard v-if="profile.bio">
      <template #header>
        <h3 class="profile__section">{{ t('profile.sections.about') }}</h3>
      </template>
      <p class="profile__bio">{{ profile.bio }}</p>
    </PmCard>

    <PmCard>
      <template #header>
        <h3 class="profile__section">{{ t('profile.sections.credits') }}</h3>
      </template>
      <ul v-if="profile.credits.length > 0" class="profile__credits" data-test="profile-credits">
        <li v-for="(credit, i) in profile.credits" :key="i" class="profile__credit">
          <span class="profile__credit-title">{{ credit.title }}</span>
          <span class="profile__credit-meta"
            >{{ credit.role }}<template v-if="credit.year"> · {{ credit.year }}</template></span
          >
        </li>
      </ul>
      <p v-else class="profile__empty">{{ t('profile.empty.credits') }}</p>
    </PmCard>

    <PmCard>
      <template #header>
        <h3 class="profile__section">{{ t('profile.sections.skills') }}</h3>
      </template>
      <ul v-if="profile.skills.length > 0" class="profile__skills">
        <li v-for="skill in profile.skills" :key="skill" class="profile__skill">{{ skill }}</li>
      </ul>
      <p v-else class="profile__empty">{{ t('profile.empty.skills') }}</p>
    </PmCard>
  </div>
</template>

<style scoped>
.profile {
  display: grid;
  gap: var(--sp-5);
}
.profile__hero {
  overflow: hidden;
}
.profile__band {
  height: var(--sp-10);
  background:
    linear-gradient(90deg, var(--red-glow2), transparent 60%),
    linear-gradient(270deg, var(--info-glow), transparent 70%), var(--card2);
}
.profile__identity {
  display: grid;
  justify-items: start;
  gap: var(--sp-2);
  padding: 0 var(--sp-7) var(--sp-7);
}
.profile__avatar {
  margin-top: calc(-1 * var(--avatar-xl) / 2);
}
.profile__name {
  margin: var(--sp-3) 0 0;
  font-size: var(--fs-2xl);
  font-weight: var(--fw-heavy);
}
.profile__headline {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
}
.profile__subline {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-md);
}
.profile__chips,
.profile__links,
.profile__skills {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.profile__link {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  padding: var(--sp-1) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  color: var(--text);
  font-size: var(--fs-sm);
  text-decoration: none;
}
.profile__link:hover {
  border-color: var(--red-line);
}
.profile__section {
  margin: 0;
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.profile__bio {
  margin: 0;
  white-space: pre-line;
}
.profile__credits {
  display: grid;
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  list-style: none;
}
.profile__credit {
  display: grid;
  gap: var(--sp-1);
}
.profile__credit-title {
  font-weight: var(--fw-semibold);
}
.profile__credit-meta,
.profile__empty {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.profile__skill {
  padding: var(--sp-1) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card2);
  font-size: var(--fs-sm);
}
</style>
