<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import type { NotificationResource } from '@/api/generated/prodmee'
import { fullDate, relativeTime } from '@/shared/time'
import { leadsSomewhere, notificationTarget } from './notificationTarget'
import { notificationText } from './notificationText'

/*
 * Notification rows (P1-05; the prototype's message list, 5994-6036): a red dot when unread, the
 * sentence, and the relative time with the full date as its title. A row is a button: it marks the
 * notification read, and opens what it is about when it leads somewhere (P2-02 review R2: a project
 * you were added to, if you can still see it; otherwise the notifications page; half 2 walk G4: a
 * co-production, in the recipient's own company).
 */
defineProps<{ items: NotificationResource[] }>()
const emit = defineEmits<{ read: [id: string]; navigated: [] }>()
const { t, locale } = useI18n()
const router = useRouter()
const route = useRoute()

function leads(n: NotificationResource): boolean {
  return leadsSomewhere(n)
}

async function open(n: NotificationResource): Promise<void> {
  if (!n.read) emit('read', n.id)
  const to = await notificationTarget(n)
  if (to === null) return
  if (route.path !== to) await router.push(to)
  emit('navigated')
}
</script>

<template>
  <ul class="notes">
    <li v-for="n in items" :key="n.id">
      <button
        type="button"
        class="note"
        :class="{ 'note--unread': !n.read, 'note--link': leads(n) }"
        :data-test="`notification-${n.type}`"
        @click="open(n)"
      >
        <span class="note__dot" :aria-label="n.read ? undefined : t('notifications.unread')" />
        <span class="note__text">{{ notificationText(n, t) }}</span>
        <time class="note__time" :datetime="n.createdAt" :title="fullDate(n.createdAt, locale)">{{
          relativeTime(n.createdAt, locale)
        }}</time>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.notes {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}
.note {
  display: grid;
  grid-template-columns: var(--sp-3) minmax(0, 1fr) auto;
  align-items: baseline;
  gap: var(--sp-3);
  width: 100%;
  padding: var(--sp-4) var(--sp-5);
  border: 0;
  border-bottom: var(--hairline) solid var(--border);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-md);
  text-align: left;
  cursor: default;
}
.note--link {
  cursor: pointer;
}
.note--unread {
  color: var(--text);
  cursor: pointer;
}
.note--unread:hover {
  background: var(--card2);
}
.note__dot {
  width: var(--sp-3);
  height: var(--sp-3);
  border-radius: var(--r-round);
}
.note--unread .note__dot {
  background: var(--red);
}
.note__time {
  color: var(--text3);
  font-size: var(--fs-xs);
  white-space: nowrap;
}
</style>
