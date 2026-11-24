<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { CircleCheck, CircleX, Info, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'
import { TOAST_MS, dismissToast, toastState, type Toast } from './toast'

/*
 * Toast stack (prototype .toast, line 827): bottom centre, announced politely. Each toast closes
 * after 5 s; a real mouse hover or keyboard focus on the stack pauses that (P2-03 walk fix W3: a
 * tap never pauses it, and a hover that never leaves cannot hold a toast up on a phone).
 *
 * Its distance from the bottom is `--pm-toaster-bottom` (default `--sp-7`): a panel with its own
 * composer at the bottom (Sícala on a phone) raises the stack above it.
 */
const { t } = useI18n()
const timers = new Map<number, ReturnType<typeof setTimeout>>()
const reasons = new Set<'hover' | 'focus'>()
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

function pause(reason: 'hover' | 'focus'): void {
  reasons.add(reason)
  paused = true
  timers.forEach((timer) => clearTimeout(timer))
  timers.clear()
}

function resume(reason: 'hover' | 'focus'): void {
  reasons.delete(reason)
  if (reasons.size > 0) return
  paused = false
  toastState.toasts.forEach(schedule)
}

/** Only a mouse hovers; a touch or a pen tap fires pointerenter too, and never a matching leave. */
function onPointerEnter(event: PointerEvent): void {
  if (event.pointerType === 'mouse') pause('hover')
}

/** Keyboard focus pauses (a person reading with a screen reader); focus from a tap does not. */
function onFocusIn(event: FocusEvent): void {
  const target = event.target
  if (!(target instanceof Element)) return
  let keyboard = true
  try {
    keyboard = target.matches(':focus-visible')
  } catch {
    // An engine without :focus-visible: treat focus as the keyboard's (the safe side).
  }
  if (keyboard) pause('focus')
}

watch(
  () => [...toastState.toasts],
  (list) => list.forEach(schedule),
  { immediate: true },
)
onBeforeUnmount(() => pause('focus'))

const icons = { ok: CircleCheck, info: Info, error: CircleX }
</script>

<template>
  <div
    class="pm-toaster"
    role="region"
    :aria-label="t('ui.notifications')"
    @pointerenter="onPointerEnter"
    @pointerleave="resume('hover')"
    @focusin="onFocusIn"
    @focusout="resume('focus')"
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
  bottom: var(--pm-toaster-bottom, var(--sp-7));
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
  /* CH-001 part 4: the raised surface, radius 10, the one overlay shadow; positions unchanged. */
  border: var(--hairline) solid var(--border);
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
