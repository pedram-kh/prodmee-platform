<script setup lang="ts">
import {
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'
import { X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'

/*
 * Modal dialog (Reka UI: focus trapped, Escape and the scrim close, focus returns to the opener).
 * The prototype's look (lines 628-643): card, 3px red top bar, head, body, foot; a full-screen
 * sheet at phone width.
 * `busy` (P2-04 re-walk STOP): the dialog is not ready for input yet (its lists are loading);
 * it is marked aria-busy, so assistive tech and the e2e helper wait for it to settle.
 */
const open = defineModel<boolean>('open', { required: true })
const props = withDefaults(
  defineProps<{
    title: string
    description?: string
    size?: 'md' | 'sm' | 'lg'
    initialFocus?: string
    busy?: boolean
  }>(),
  { description: undefined, size: 'md', initialFocus: undefined, busy: false },
)

/** Focus a chosen element when the dialog opens (a CSS selector inside it), not the first one. */
function onOpenAutoFocus(event: Event): void {
  if (!props.initialFocus) return
  const target = (event.target as HTMLElement | null)?.querySelector<HTMLElement>(
    props.initialFocus,
  )
  if (target) {
    event.preventDefault()
    target.focus()
  }
}
const { t } = useI18n()
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="pm-dialog__scrim" />
      <DialogContent
        class="pm-dialog"
        :class="`pm-dialog--${size}`"
        :aria-busy="busy ? 'true' : undefined"
        @open-auto-focus="onOpenAutoFocus"
      >
        <header class="pm-dialog__head">
          <DialogTitle class="pm-dialog__title">{{ title }}</DialogTitle>
          <DialogDescription v-if="description" class="pm-dialog__description">{{
            description
          }}</DialogDescription>
          <DialogClose class="pm-dialog__close" :aria-label="t('ui.close')">
            <PmIcon :icon="X" />
          </DialogClose>
        </header>
        <div class="pm-dialog__body">
          <slot />
        </div>
        <footer v-if="$slots.footer" class="pm-dialog__foot">
          <slot name="footer" />
        </footer>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.pm-dialog__scrim {
  position: fixed;
  inset: 0;
  z-index: var(--z-dialog);
  background: var(--scrim);
  backdrop-filter: blur(var(--scrim-blur));
}
.pm-dialog {
  position: fixed;
  top: 50%;
  left: 50%;
  z-index: var(--z-dialog);
  width: min(calc(100vw - 2 * var(--sp-7)), var(--dialog-w));
  max-height: calc(100vh - 2 * var(--sp-7));
  overflow: auto;
  transform: translate(-50%, -50%);
  /* CH-001 part 4: the raised surface, radius 10, the one overlay shadow. */
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card2);
  box-shadow: var(--shadow-dialog);
}
.pm-dialog--sm {
  width: min(calc(100vw - 2 * var(--sp-7)), var(--dialog-w-sm));
}
.pm-dialog--lg {
  width: min(calc(100vw - 2 * var(--sp-7)), var(--dialog-w-lg));
}
.pm-dialog__head {
  position: relative;
  padding: var(--sp-7) var(--sp-8) var(--sp-5);
  border-bottom: var(--hairline) solid var(--border);
}
.pm-dialog__title {
  margin: 0;
  padding-right: var(--sp-8);
  font-size: var(--fs-xl);
  font-weight: var(--fw-heavy);
}
.pm-dialog__description {
  margin-top: var(--sp-2);
  color: var(--text2);
  font-size: var(--fs-md);
}
.pm-dialog__close {
  position: absolute;
  top: var(--sp-6);
  right: var(--sp-6);
  display: grid;
  place-items: center;
  padding: var(--sp-2);
  border: 0;
  border-radius: var(--r);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.pm-dialog__close:hover {
  background: var(--border);
  color: var(--text);
}
.pm-dialog__body {
  display: grid;
  gap: var(--sp-6);
  padding: var(--sp-7) var(--sp-8);
}
/* A long form: its one column is the dialog's width, never its content's (no sideways scroll). */
.pm-dialog--lg .pm-dialog__body {
  grid-template-columns: minmax(0, 1fr);
}
.pm-dialog__foot {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: var(--sp-3);
  padding: var(--sp-5) var(--sp-8) var(--sp-7);
  border-top: var(--hairline) solid var(--border);
}
@media (max-width: 760px) {
  .pm-dialog,
  .pm-dialog--sm,
  .pm-dialog--lg {
    top: auto;
    bottom: 0;
    left: 0;
    width: 100%;
    max-height: 92vh;
    transform: none;
    border-radius: var(--r-lg) var(--r-lg) 0 0;
  }
  /* P3: the wide dialog fills the phone's screen (a long form). */
  .pm-dialog--lg {
    top: 0;
    max-height: none;
    border-radius: 0;
  }
  .pm-dialog__head,
  .pm-dialog__body,
  .pm-dialog__foot {
    padding-right: var(--sp-6);
    padding-left: var(--sp-6);
  }
}
</style>
