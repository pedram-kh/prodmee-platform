<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { fullDate, relativeTime } from '@/shared/time'
import { useDealLabels, type ThreadMessage } from './deals'

/*
 * P4 run 2: an offer's conversation (prototype threadMsg, N4795–4799): each message with its side,
 * author, kind and time, its terms as name and value rows, and its note. The viewer's own side is
 * on the right in the accent tint, the other side's on the left; Prodmee's pause and return of the
 * offer are muted notes with their reason.
 */
const props = defineProps<{ messages: ThreadMessage[]; mine: 'producer' | 'writer' }>()
const { t, locale } = useI18n()
const labels = useDealLabels()

function who(m: ThreadMessage): string {
  return m.author ?? t(`content.deals.thread.${m.side}`)
}
function muted(m: ThreadMessage): boolean {
  return m.side === 'prodmee'
}
function prodmeeNote(m: ThreadMessage): string {
  return m.kind === 'freeze'
    ? t('content.deals.thread.freezeNote', { reason: labels.frozenReason(m.reason) })
    : t('content.deals.thread.resumeNote')
}
const sideClass = (m: ThreadMessage) =>
  muted(m)
    ? 'thread__msg--prodmee'
    : m.side === props.mine
      ? 'thread__msg--me'
      : 'thread__msg--them'
</script>

<template>
  <ol class="thread" data-test="deal-thread">
    <li
      v-for="m in messages"
      :key="m.id"
      class="thread__msg"
      :class="sideClass(m)"
      data-test="thread-message"
      :data-kind="m.kind"
      :data-side="m.side"
    >
      <p v-if="muted(m)" class="thread__prodmee" data-test="thread-prodmee">
        <span class="thread__head">
          <span class="thread__who">{{ t('content.deals.thread.prodmee') }}</span>
          <span aria-hidden="true">·</span>
          <time :datetime="m.createdAt" :title="fullDate(m.createdAt, locale)">{{
            relativeTime(m.createdAt, locale)
          }}</time>
        </span>
        <span>{{ prodmeeNote(m) }}</span>
      </p>
      <template v-else>
        <p class="thread__head">
          <span class="thread__who" data-test="thread-author">{{ who(m) }}</span>
          <span aria-hidden="true">·</span>
          <span class="thread__kind" data-test="thread-kind">{{
            t(`content.deals.thread.kinds.${m.kind}`)
          }}</span>
          <span aria-hidden="true">·</span>
          <time :datetime="m.createdAt" :title="fullDate(m.createdAt, locale)">{{
            relativeTime(m.createdAt, locale)
          }}</time>
        </p>
        <dl v-if="m.terms && m.terms.length > 0" class="thread__terms" data-test="thread-terms">
          <div v-for="(term, i) in m.terms" :key="i" class="thread__term">
            <dt>{{ term.label }}</dt>
            <dd>{{ term.value }}</dd>
          </div>
        </dl>
        <p v-if="m.note" class="thread__note" data-test="thread-note">
          {{ t('content.deals.thread.quoted', { note: m.note }) }}
        </p>
      </template>
    </li>
  </ol>
</template>

<style scoped>
.thread {
  display: flex;
  flex-direction: column;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.thread__msg {
  max-width: min(36rem, 90%);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-lg);
}
.thread__msg--them {
  align-self: flex-start;
  background: var(--card2);
}
.thread__msg--me {
  align-self: flex-end;
  border-color: var(--red-line);
  background: var(--red-glow2);
}
.thread__msg--prodmee {
  align-self: center;
  border-style: dashed;
  background: transparent;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.thread__prodmee {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
}
.thread__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2);
  margin: 0 0 var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.thread__prodmee .thread__head {
  margin: 0;
}
.thread__who {
  color: var(--text2);
}
.thread__kind {
  color: var(--red-text);
}
.thread__terms {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
}
.thread__term {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--sp-1) var(--sp-4);
  font-size: var(--fs-sm);
}
.thread__term dt {
  color: var(--text2);
}
.thread__term dd {
  margin: 0;
  font-weight: var(--fw-semibold);
  overflow-wrap: anywhere;
}
.thread__note {
  margin: var(--sp-2) 0 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  font-style: italic;
  overflow-wrap: anywhere;
  white-space: pre-line;
}
</style>
