<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { MemberResource } from '@/api/generated/prodmee'
import { PmAvatar, PmBadge, PmButton, PmPopover } from '@/shared/design-system'
import { displayName } from '@/shared/profile/displayNames'

/*
 * The mini profile card on the Team list (P1-04, D8, P14 = A; prototype .mpf, 5804-5868): the name
 * opens it; it shows the photo, main role, headline, "cities · languages · credits" and
 * availability, and links to the full profile. No Connect / Follow / Message (phase 5).
 */
const props = defineProps<{ member: MemberResource }>()
const { t, locale } = useI18n()

// CH-007 F5: the server sends the name shown for the person (one rule, PersonName); not composed here.
const name = computed(() => props.member.user.name)
const meta = computed(() => {
  const p = props.member.profile
  if (!p) return ''
  return [
    p.locations.map((l) => l.city ?? displayName('region', l.country, locale.value)).join(', '),
    p.languages.map((code) => displayName('language', code, locale.value)).join(', '),
    p.creditCount > 0 ? t('profile.creditsCount', p.creditCount) : '',
  ]
    .filter((part) => part !== '')
    .join(' · ')
})
</script>

<template>
  <PmPopover :label="t('profile.cardLabel', { name })">
    <template #trigger>
      <button type="button" class="member" data-test="member-card-open">
        <PmAvatar :name="name" :src="member.profile?.photo?.sm" size="sm" />
        <span class="member__name">{{ member.user.name }}</span>
      </button>
    </template>
    <div class="card" data-test="member-card">
      <div class="card__band" aria-hidden="true" />
      <div class="card__body">
        <PmAvatar :name="name" :src="member.profile?.photo?.lg" size="xl" class="card__avatar" />
        <p class="card__name">{{ name }}</p>
        <p v-if="member.profile?.primaryRole" class="card__role">
          {{ member.profile.primaryRole }}
        </p>
        <p v-if="member.profile?.headline" class="card__headline">{{ member.profile.headline }}</p>
        <p v-if="meta" class="card__meta">{{ meta }}</p>
        <PmBadge v-if="member.profile?.availability" tone="ok" dot>{{
          member.profile.availability
        }}</PmBadge>
        <PmButton size="sm" :to="`/team/${member.id}`" data-test="member-card-view">{{
          t('profile.view')
        }}</PmButton>
      </div>
    </div>
  </PmPopover>
</template>

<style scoped>
.member {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-3);
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-weight: var(--fw-semibold);
  text-align: left;
  cursor: pointer;
}
.member:hover .member__name {
  text-decoration: underline;
}
.card__band {
  height: var(--sp-9);
  background:
    linear-gradient(90deg, var(--red-glow2), transparent 60%),
    linear-gradient(270deg, var(--info-glow), transparent 70%), var(--card2);
}
.card__body {
  display: grid;
  justify-items: start;
  gap: var(--sp-2);
  padding: 0 var(--sp-6) var(--sp-6);
}
.card__avatar {
  margin-top: calc(-1 * var(--avatar-xl) / 2);
}
.card__name {
  margin: var(--sp-2) 0 0;
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
}
.card__role,
.card__headline,
.card__meta {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.card__role {
  color: var(--text);
}
</style>
