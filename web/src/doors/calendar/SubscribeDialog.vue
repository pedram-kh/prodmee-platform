<script setup lang="ts">
import { ref, watch } from 'vue'
import { Copy, RefreshCw, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeCalendarFeedDestroy,
  v1MeCalendarFeedShow,
  v1MeCalendarFeedStore,
  v1MeCalendarFeedUpdate,
  type CalendarFeedResource,
} from '@/api/generated/prodmee'
import { errorMessageKey } from '@/api/errors'
import { PmButton, PmDialog, PmInput, PmNotice, useConfirm, useToast } from '@/shared/design-system'

/*
 * Subscribe (CH-010 T6, P8): a private, read-only link a person adds to Google, Outlook or Apple
 * Calendar. Off until made (T6d); events only, or events and my task due dates; copy, replace (the
 * old address stops at once, T6c), turn off. The notes: Google refreshes slowly (T6h), and anyone
 * with the link reads the event titles and project names in it (T6f). While the company has links
 * off, it says so and nothing can be made.
 */
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()

const feed = ref<CalendarFeedResource | null>(null)
const busy = ref(false)
const failure = ref<string | null>(null)
const tasks = ref(false)

watch(
  open,
  async (now) => {
    if (!now) return
    failure.value = null
    const response = await v1MeCalendarFeedShow()
    if (response.status === 200) {
      feed.value = response.data.data
      tasks.value = feed.value.includeTasks
    } else failure.value = t(errorMessageKey(response.data, response.status))
  },
  { immediate: true },
)

async function make(): Promise<void> {
  busy.value = true
  failure.value = null
  const response = await v1MeCalendarFeedStore({ includeTasks: tasks.value })
  busy.value = false
  if (response.status === 201) {
    const replaced = feed.value?.enabled === true
    feed.value = response.data.data
    toast.show(t(replaced ? 'calendar.feed.replaced' : 'calendar.feed.made'), 'ok')
  } else failure.value = t(errorMessageKey(response.data, response.status))
}

async function replace(): Promise<void> {
  const ok = await confirm({
    title: t('calendar.feed.replaceTitle'),
    message: t('calendar.feed.replaceConfirm'),
    confirmLabel: t('calendar.feed.replace'),
  })
  if (ok) await make()
}

async function choose(include: boolean): Promise<void> {
  tasks.value = include
  if (!feed.value?.enabled) return
  const response = await v1MeCalendarFeedUpdate({ includeTasks: include })
  if (response.status === 200) feed.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}

async function turnOff(): Promise<void> {
  const ok = await confirm({
    title: t('calendar.feed.offTitle'),
    message: t('calendar.feed.offConfirm'),
    confirmLabel: t('calendar.feed.off'),
    danger: true,
  })
  if (!ok) return
  const response = await v1MeCalendarFeedDestroy()
  if (response.status === 204) {
    feed.value = feed.value ? { ...feed.value, enabled: false, url: null } : null
    toast.show(t('calendar.feed.turnedOff'), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

async function copy(): Promise<void> {
  if (!feed.value?.url) return
  try {
    await navigator.clipboard.writeText(feed.value.url)
    toast.show(t('calendar.feed.copied'), 'ok')
  } catch {
    toast.show(t('calendar.feed.copyFailed'), 'error')
  }
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    :title="t('calendar.feed.title')"
    :description="t('calendar.feed.what')"
  >
    <div class="feed" data-test="subscribe-dialog">
      <PmNotice v-if="feed && !feed.allowed" tone="info" data-test="feed-not-allowed">{{
        t('calendar.feed.notAllowed')
      }}</PmNotice>
      <template v-else-if="feed">
        <fieldset class="feed__choice">
          <legend class="feed__legend">{{ t('calendar.feed.includes') }}</legend>
          <label class="feed__option">
            <input
              type="radio"
              name="feed-include"
              :checked="!tasks"
              data-test="feed-events-only"
              @change="choose(false)"
            />
            {{ t('calendar.feed.eventsOnly') }}
          </label>
          <label class="feed__option">
            <input
              type="radio"
              name="feed-include"
              :checked="tasks"
              data-test="feed-with-tasks"
              @change="choose(true)"
            />
            {{ t('calendar.feed.withTasks') }}
          </label>
        </fieldset>
        <div v-if="feed.enabled && feed.url" class="feed__link">
          <label class="visually-hidden" for="feed-url">{{ t('calendar.feed.address') }}</label>
          <PmInput id="feed-url" :model-value="feed.url" readonly data-test="feed-url" />
          <PmButton :icon="Copy" data-test="feed-copy" @click="copy">{{
            t('calendar.feed.copy')
          }}</PmButton>
        </div>
        <ul class="feed__notes">
          <li>{{ t('calendar.feed.howTo') }}</li>
          <li data-test="feed-google-note">{{ t('calendar.feed.googleSlow') }}</li>
          <li class="feed__risk" data-test="feed-risk">{{ t('calendar.feed.risk') }}</li>
        </ul>
      </template>
      <PmNotice v-if="failure" tone="error">{{ failure }}</PmNotice>
    </div>
    <template #footer>
      <template v-if="feed?.allowed">
        <PmButton
          v-if="feed.enabled"
          :icon="Trash2"
          variant="danger"
          data-test="feed-off"
          @click="turnOff"
          >{{ t('calendar.feed.off') }}</PmButton
        >
        <PmButton
          v-if="feed.enabled"
          :icon="RefreshCw"
          :loading="busy"
          data-test="feed-replace"
          @click="replace"
          >{{ t('calendar.feed.replace') }}</PmButton
        >
        <PmButton v-else variant="primary" :loading="busy" data-test="feed-make" @click="make">{{
          t('calendar.feed.make')
        }}</PmButton>
      </template>
      <PmButton @click="open = false">{{ t('ui.close') }}</PmButton>
    </template>
  </PmDialog>
</template>

<style scoped>
.feed {
  display: grid;
  gap: var(--sp-4);
}
.feed__choice {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  border: 0;
}
.feed__legend {
  padding: 0;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
}
.feed__option {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  color: var(--text);
  font-size: var(--fs-sm);
}
.feed__link {
  display: flex;
  gap: var(--sp-2);
}
.feed__link > :first-child {
  flex: 1;
  min-width: 0;
}
.feed__notes {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding-left: var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-xs);
}
.feed__risk {
  color: var(--warn);
}
</style>
