<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { CircleCheck, CircleX, Info, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'
import { TOAST_MS, dismissToast, toastState, type Toast } from './toast'

/*
 * Toast stack (prototype .toast, line 827): bottom centre, announced politely. Each toast closes
 * after 5 s; hovering or focusing the stack pauses that.
 */
const { t } = useI18n()
const timers = new Map<number, ReturnType<typeof setTimeout>>()
let paused = false

function schedule(toast: Toast): void {
  if (timers.has(toast.id) || paused) return
  timers.set(
    toast.id,
    setTimeout(() => {
      timers.delete(toast.id)
      dismissToast(toast.id)
    }, TOAST_MS),
  )
}

function pause(): void {
  paused = true
  timers.forEach((timer) => clearTimeout(timer))
  timers.clear()
}

function resume(): void {
  paused = false
  toastState.toasts.forEach(schedule)
}

watch(
  () => [...toastState.toasts],
  (list) => list.forEach(schedule),
  { immediate: true },
)
onBeforeUnmount(pause)

const icons = { ok: CircleCheck, info: Info, error: CircleX }
</script>

<template>
  <div
    class="pm-toaster"
    role="region"
    :aria-label="t('ui.notifications')"
    @mouseenter="pause"
    @mouseleave="resume"
    @focusin="pause"
    @focusout="resume"
  >
    <div aria-live="polite" aria-atomic="false" class="pm-toaster__live">
      <div
        v-for="toast in toastState.toasts"
        :key="toast.id"
        class="pm-toast"
        :class="`pm-toast--${toast.tone}`"
        data-test="toast"
      >
        <PmIcon :icon="icons[toast.tone]" class="pm-toast__icon" />
        <span class="pm-toast__message">{{ toast.message }}</span>
        <button
          type="button"
          class="pm-toast__dismiss"
          :aria-label="t('ui.dismiss')"
          @click="dismissToast(toast.id)"
        >
          <PmIcon :icon="X" size="sm" />
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pm-toaster {
  position: fixed;
  bottom: var(--sp-7);
  left: 50%;
  z-index: var(--z-toast);
  width: min(calc(100vw - 2 * var(--sp-5)), var(--dialog-w-sm));
  transform: translateX(-50%);
  pointer-events: none;
}
.pm-toaster__live {
  display: grid;
  gap: var(--sp-3);
}
.pm-toast {
  display: flex;
  align-items: center;
  gap: var(--sp-4);
  padding: var(--sp-4) var(--sp-5);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-lg);
  background: var(--card2);
  box-shadow: var(--shadow-toast);
  font-size: var(--fs-md);
  pointer-events: auto;
}
.pm-toast__message {
  flex: 1;
}
.pm-toast--ok .pm-toast__icon {
  color: var(--ok);
}
.pm-toast--info .pm-toast__icon {
  color: var(--info-text);
}
.pm-toast--error {
  border-color: var(--danger);
}
.pm-toast--error .pm-toast__icon {
  color: var(--danger-text);
}
.pm-toast__dismiss {
  display: grid;
  place-items: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
</style>
