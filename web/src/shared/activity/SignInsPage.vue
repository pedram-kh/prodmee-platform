<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { KeyRound } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1MeSignIns } from '@/api/generated/prodmee'
import { PmButton, PmCard, PmEmptyState, PmPageHeader, PmSkeleton } from '@/shared/design-system'
import { fullDate, relativeTime } from '@/shared/time'

/*
 * Your sign-in history (P1-05, D4): when you signed in or out, and failed or locked attempts on
 * your account. When, not where: no IP address or device is recorded (P3 = A; TD for the device
 * list in P1-07).
 */
interface SignIn {
  id: string
  event: string
  createdAt: string
  reason: string | null
}

const { t, locale } = useI18n()
const items = ref<SignIn[]>([])
const cursor = ref<string | null>(null)
const loaded = ref(false)

async function load(more = false): Promise<void> {
  const response = await v1MeSignIns({
    limit: 50,
    ...(more && cursor.value ? { cursor: cursor.value } : {}),
  })
  if (response.status !== 200) return
  const rows = response.data.data as SignIn[]
  items.value = more ? [...items.value, ...rows] : rows
  cursor.value = response.data.meta.nextCursor ?? null
  loaded.value = true
}

onMounted(() => void load())
</script>

<template>
  <div class="page">
    <PmPageHeader :title="t('signIns.title')" />
    <p class="page__note">{{ t('signIns.note') }}</p>
    <PmSkeleton v-if="!loaded" />
    <PmCard v-else-if="items.length === 0">
      <PmEmptyState :title="t('signIns.empty')" :icon="KeyRound" />
    </PmCard>
    <PmCard v-else :padded="false">
      <ul class="log" data-test="sign-ins">
        <li v-for="s in items" :key="s.id" class="log__row" :data-test="`sign-in-${s.event}`">
          <span
            :class="{ log__warn: s.event !== 'auth.signed_in' && s.event !== 'auth.signed_out' }"
            >{{ t(`signIns.events.${s.event}${s.reason ? '.' + s.reason : ''}`) }}</span
          >
          <time class="log__time" :datetime="s.createdAt" :title="fullDate(s.createdAt, locale)">{{
            relativeTime(s.createdAt, locale)
          }}</time>
        </li>
      </ul>
    </PmCard>
    <PmButton v-if="cursor" @click="load(true)">{{ t('activity.loadMore') }}</PmButton>
  </div>
</template>

<style scoped>
.page {
  display: grid;
  gap: var(--sp-5);
}
.page__note {
  margin: calc(-1 * var(--sp-3)) 0 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.log {
  margin: 0;
  padding: 0;
  list-style: none;
}
.log__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--sp-5);
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
  font-size: var(--fs-md);
}
.log__row:last-child {
  border-bottom: 0;
}
.log__warn {
  color: var(--warn);
}
.log__time {
  flex: none;
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
