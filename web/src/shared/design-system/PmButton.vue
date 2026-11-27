<script setup lang="ts">
import { computed, type Component } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import PmIcon from './PmIcon.vue'
import PmSpinner from './PmSpinner.vue'

/*
 * Button (prototype .btn, line 695): primary (red), secondary (outline), soft (DESIGN-SYSTEM.md §6:
 * accent-subtle fill, accent-text label, no border), success (P3 walk F2: the same soft fill in the
 * success tone, for approve and advance in Greenlight only; it is not the page's filled primary),
 * ghost, danger; md and sm. At most one filled primary per page.
 * Icon-only buttons need `label` (it becomes the accessible name, and the tooltip: CH-001 Pedram's
 * look F3). `to` renders a RouterLink.
 */
const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'soft' | 'success' | 'ghost' | 'danger'
    size?: 'md' | 'sm'
    type?: 'button' | 'submit' | 'reset'
    icon?: Component
    iconOnly?: boolean
    label?: string
    loading?: boolean
    disabled?: boolean
    to?: RouteLocationRaw
  }>(),
  {
    variant: 'secondary',
    size: 'md',
    type: 'button',
    icon: undefined,
    iconOnly: false,
    label: undefined,
    loading: false,
    disabled: false,
    to: undefined,
  },
)

if (props.iconOnly && !props.label) {
  throw new Error('PmButton: an icon-only button needs a label')
}

const classes = computed(() => [
  'pm-button',
  `pm-button--${props.variant}`,
  `pm-button--${props.size}`,
  { 'pm-button--icon-only': props.iconOnly },
])
</script>

<template>
  <RouterLink
    v-if="to"
    :to="to"
    :class="classes"
    :aria-label="iconOnly ? label : undefined"
    :title="iconOnly ? label : undefined"
  >
    <PmIcon v-if="icon" :icon="icon" size="sm" />
    <slot v-if="!iconOnly" />
  </RouterLink>
  <button
    v-else
    :type="type"
    :class="classes"
    :disabled="disabled || loading"
    :aria-busy="loading ? 'true' : undefined"
    :aria-label="iconOnly ? label : undefined"
    :title="iconOnly ? label : undefined"
  >
    <PmSpinner v-if="loading" size="sm" />
    <PmIcon v-else-if="icon" :icon="icon" size="sm" />
    <slot v-if="!iconOnly" />
  </button>
</template>

<style scoped>
.pm-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--sp-3);
  /*
   * CH-001: the height comes from the control tokens (40, small 32), not from padding plus the
   * label's line, so a button is as high as the inputs beside it; the label is centred.
   */
  min-height: var(--control-h);
  padding: 0 var(--sp-6);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r);
  background: transparent;
  color: var(--text);
  font-size: var(--fs-sm);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
  text-decoration: none;
  cursor: pointer;
  transition:
    background var(--t),
    border-color var(--t),
    color var(--t);
}
.pm-button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.pm-button:hover:not(:disabled) {
  border-color: var(--text3);
}
.pm-button--primary {
  border-color: var(--red);
  background: var(--red);
  color: var(--on-red);
}
.pm-button--primary:hover:not(:disabled) {
  border-color: var(--red2);
  background: var(--red2);
}
.pm-button--secondary {
  color: var(--text2);
}
/* Soft (DESIGN-SYSTEM.md §6): a positive action that is not the page's one primary. */
.pm-button--soft {
  border-color: transparent;
  background: var(--red-glow2);
  color: var(--red-text);
}
.pm-button--soft:hover:not(:disabled) {
  border-color: var(--red-line);
}
/* Success (P3 walk F2): approve and advance in Greenlight; the success tone, soft. */
.pm-button--success {
  border-color: transparent;
  background: var(--success-subtle);
  color: var(--success-text);
}
.pm-button--success:hover:not(:disabled) {
  border-color: var(--success-line);
}
.pm-button--ghost {
  border-color: transparent;
  color: var(--text2);
}
.pm-button--ghost:hover:not(:disabled) {
  border-color: transparent;
  background: var(--card);
  color: var(--text);
}
.pm-button--danger {
  border-color: var(--danger);
  color: var(--danger-text);
}
.pm-button--danger:hover:not(:disabled) {
  border-color: var(--danger);
  background: var(--danger-glow);
}
.pm-button--sm {
  min-height: var(--control-h-sm);
  padding: 0 var(--sp-4);
}
/* Icon-only buttons stay square: as wide as they are high. */
.pm-button--icon-only {
  padding: 0;
  min-width: var(--control-h);
}
.pm-button--sm.pm-button--icon-only {
  min-width: var(--control-h-sm);
  padding: 0;
}
/*
 * CH-001 icon hover (DESIGN-SYSTEM.md §8, Pedram): an icon-only button's icon grows about 10% and
 * lifts 2px on hover, and settles to 96% on press; 150ms ease, transform only, so nothing around it
 * moves. Not on a disabled button; none under reduced motion.
 */
.pm-button--icon-only .pm-icon {
  transition: transform var(--t-fast) ease;
}
.pm-button--icon-only:hover:not(:disabled) .pm-icon {
  transform: var(--icon-hover);
}
.pm-button--icon-only:active:not(:disabled) .pm-icon {
  transform: var(--icon-press);
}
@media (prefers-reduced-motion: reduce) {
  .pm-button--icon-only .pm-icon,
  .pm-button--icon-only:hover:not(:disabled) .pm-icon,
  .pm-button--icon-only:active:not(:disabled) .pm-icon {
    transition: none;
    transform: none;
  }
}
</style>
