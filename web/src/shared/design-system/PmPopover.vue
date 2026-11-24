<script setup lang="ts">
import { PopoverClose, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'

/*
 * Popover (P1-04, P14 = A: the mini profile card; prototype .mpf, lines 5804-5868). Opened by
 * clicking its trigger (a slot); Escape and a click outside close it and focus returns to the
 * trigger. Not modal: it traps nothing. `label` names the dialog for screen readers.
 */
withDefaults(defineProps<{ label: string; align?: 'start' | 'center' | 'end' }>(), {
  align: 'start',
})
const open = defineModel<boolean>('open', { default: false })
const { t } = useI18n()
</script>

<template>
  <PopoverRoot v-model:open="open">
    <PopoverTrigger as-child>
      <slot name="trigger" />
    </PopoverTrigger>
    <PopoverPortal>
      <PopoverContent
        class="pm-popover"
        :align="align"
        :side-offset="6"
        :collision-padding="8"
        :aria-label="label"
        data-test="popover"
      >
        <PopoverClose class="pm-popover__close" :aria-label="t('popover.close')">
          <PmIcon :icon="X" size="sm" />
        </PopoverClose>
        <slot />
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>

<!--
  Not scoped (the P1-03 F5 lesson): Reka wraps popper content in its own positioning element and
  Vue puts the scope attribute on that wrapper, so scoped rules would never reach .pm-popover. The
  layer is --z-dropdown, above the phone drawer and dialogs. The pm-popover class names are unique
  to this component.
-->
<style>
.pm-popover {
  position: relative;
  z-index: var(--z-dropdown);
  width: min(var(--popover-w), calc(100vw - 2 * var(--sp-5)));
  overflow: hidden;
  /* CH-001 part 4: the raised surface, radius 10, the one overlay shadow. */
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card2);
  box-shadow: var(--shadow-pop);
}
.pm-popover:focus-visible {
  outline: var(--focus-ring);
}
.pm-popover__close {
  position: absolute;
  top: var(--sp-3);
  right: var(--sp-3);
  z-index: var(--z-sticky);
  display: grid;
  place-items: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.pm-popover__close:hover {
  background: var(--border);
  color: var(--text);
}
</style>
