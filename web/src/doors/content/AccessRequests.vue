<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeRequestsAnswer,
  v1MeStoriesRequests,
  type AccessRequestResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmNotice,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { relativeTime } from '@/shared/time'
import type { StatusKey } from '@/shared/design-system'

/*
 * P4 run 2: the access requests on one of the writer's stories (prototype wMaterialsHTML's
 * requests, N5163–5166; Clearance Q4): the company, who asked and when, the confidentiality note
 * they ticked, and the request's status; Grant or Decline a pending one, Revoke a granted one, each
 * confirmed. Pending first (the API's order).
 */
const props = defineProps<{ storyId: string; title: string }>()
const emit = defineEmits<{ changed: [] }>()
const { t, locale } = useI18n()
const confirm = useConfirm()
const toast = useToast()

const requests = ref<AccessRequestResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref<string | null>(null)

async function load(): Promise<void> {
  const response = await v1MeStoriesRequests(props.storyId)
  if (response.status !== 200) {
    state.value = 'error'
    return
  }
  requests.value = response.data.data
  state.value = 'ready'
}
onMounted(load)
watch(
  () => props.storyId,
  () => {
    state.value = 'loading'
    void load()
  },
)

type Answer = 'grant' | 'decline' | 'revoke'
const DONE: Record<Answer, string> = {
  grant: 'content.access.granted',
  decline: 'content.access.declined',
  revoke: 'content.access.revoked',
}

async function answer(r: AccessRequestResource, what: Answer): Promise<void> {
  const company = r.companyName
  const ok = await confirm({
    title: t(`content.access.${what}Title`, { company }),
    message: t(`content.access.${what}Text`, { company, title: props.title }),
    confirmLabel: t(`content.access.${what}`),
    danger: what !== 'grant',
  })
  if (!ok) return
  busy.value = r.id
  const response = await v1MeRequestsAnswer(r.id, what)
  busy.value = null
  if (response.status === 200) {
    toast.show(t(DONE[what], { company }), 'ok')
    emit('changed')
  } else {
    toast.show(
      errorCode(response.data) === 'request_not_open'
        ? t('content.errors.request_not_open')
        : t('errors.generic'),
      'error',
    )
  }
  await load()
}

const pill = (r: AccessRequestResource) => `access.${r.status}` as StatusKey
const when = (r: AccessRequestResource) =>
  r.createdAt ? relativeTime(r.createdAt, locale.value) : ''
</script>

<template>
  <section class="requests" data-test="access-requests">
    <h2 class="requests__title">
      {{ t('content.access.title')
      }}<template v-if="state === 'ready'"> · {{ requests.length }}</template>
    </h2>
    <PmSkeleton v-if="state === 'loading'" :lines="2" />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('content.access.loadFailed')
    }}</PmNotice>
    <p v-else-if="requests.length === 0" class="requests__empty" data-test="access-requests-empty">
      {{ t('content.access.empty') }}
    </p>
    <ul v-else class="requests__list">
      <li
        v-for="r in requests"
        :key="r.id"
        class="requests__row"
        data-test="access-request"
        :data-status="r.status"
      >
        <div class="requests__body">
          <span class="requests__company" data-test="access-company">{{ r.companyName }}</span>
          <span class="requests__meta">{{
            r.requesterName
              ? t('content.access.requestedBy', { name: r.requesterName, when: when(r) })
              : t('content.access.requestedAt', { when: when(r) })
          }}</span>
          <span class="requests__note" data-test="access-acknowledged">{{
            t('content.access.acknowledged')
          }}</span>
        </div>
        <PmBadge :status="pill(r)" data-test="access-status" />
        <template v-if="r.status === 'pending'">
          <PmButton
            size="sm"
            :loading="busy === r.id"
            :aria-label="t('content.access.declineNamed', { company: r.companyName })"
            data-test="access-decline"
            @click="answer(r, 'decline')"
            >{{ t('content.access.decline') }}</PmButton
          >
          <PmButton
            size="sm"
            variant="success"
            :loading="busy === r.id"
            :aria-label="t('content.access.grantNamed', { company: r.companyName })"
            data-test="access-grant"
            @click="answer(r, 'grant')"
            >{{ t('content.access.grant') }}</PmButton
          >
        </template>
        <PmButton
          v-else-if="r.status === 'granted'"
          size="sm"
          :loading="busy === r.id"
          :aria-label="t('content.access.revokeNamed', { company: r.companyName })"
          data-test="access-revoke"
          @click="answer(r, 'revoke')"
          >{{ t('content.access.revoke') }}</PmButton
        >
      </li>
    </ul>
  </section>
</template>

<style scoped>
.requests {
  display: grid;
  gap: var(--sp-4);
}
.requests__title {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
}
.requests__empty {
  margin: 0;
  color: var(--text2);
}
.requests__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.requests__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r);
  background: var(--card2);
}
.requests__body {
  display: grid;
  flex: 1 1 14rem;
  gap: var(--sp-1);
  min-width: 0;
}
.requests__company {
  font-weight: var(--fw-semibold);
  overflow-wrap: anywhere;
}
.requests__meta,
.requests__note {
  color: var(--text3);
  font-size: var(--fs-xs);
}
</style>
