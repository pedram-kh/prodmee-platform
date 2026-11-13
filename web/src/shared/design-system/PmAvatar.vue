<script setup lang="ts">
import { computed, ref, watch } from 'vue'

/*
 * Avatar (prototype .avatar, lines 594-601): the person's photo when there is one (P1-04, D8),
 * otherwise their initials. Decorative: the name is always next to it. A photo that fails to load
 * (an expired link, offline) falls back to the initials.
 */
const props = withDefaults(
  defineProps<{
    name: string
    src?: string | null
    tone?: 'internal' | 'external'
    size?: 'sm' | 'md' | 'lg' | 'xl'
  }>(),
  {
    src: null,
    tone: 'internal',
    size: 'md',
  },
)

const failed = ref(false)
watch(
  () => props.src,
  () => (failed.value = false),
)

const initials = computed(() =>
  props.name
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join(''),
)
const showPhoto = computed(() => Boolean(props.src) && !failed.value)
</script>

<template>
  <span
    class="pm-avatar"
    :class="[`pm-avatar--${tone}`, `pm-avatar--${size}`, { 'pm-avatar--photo': showPhoto }]"
    aria-hidden="true"
    data-test="avatar"
  >
    <img
      v-if="showPhoto"
      :src="src ?? undefined"
      alt=""
      class="pm-avatar__img"
      data-test="avatar-photo"
      @error="failed = true"
    />
    <template v-else>{{ initials }}</template>
  </span>
</template>

<style scoped>
.pm-avatar {
  display: inline-grid;
  flex: none;
  place-items: center;
  overflow: hidden;
  width: var(--avatar-md);
  height: var(--avatar-md);
  border-radius: var(--r-round);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-label);
}
.pm-avatar--internal {
  background: var(--red);
  color: var(--on-red);
}
.pm-avatar--external {
  border: var(--hairline) solid var(--border2);
  background: var(--card2);
  color: var(--text2);
}
.pm-avatar--photo {
  background: var(--card2);
}
.pm-avatar__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.pm-avatar--sm {
  width: var(--avatar-sm);
  height: var(--avatar-sm);
  font-size: var(--fs-label);
}
.pm-avatar--lg {
  width: var(--avatar-lg);
  height: var(--avatar-lg);
  font-size: var(--fs-sm);
}
.pm-avatar--xl {
  width: var(--avatar-xl);
  height: var(--avatar-xl);
  border: var(--bw-accent) solid var(--card);
  font-size: var(--fs-xl);
}
</style>
