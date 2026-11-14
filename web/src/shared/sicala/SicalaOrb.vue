<script setup lang="ts">
import type { OrbState } from './sicalaStore'

/*
 * Sícala's orb (P1-06; the prototype's .sicala-orb, lines 1251-1306): a dark core with a red and
 * blue "nebula", a glint, and an arc. idle breathes; thinking spins a white-and-red arc; responding
 * pulses red. Decorative: the button around it carries the name. Motion stops when the person
 * asks for reduced motion.
 */
withDefaults(defineProps<{ state?: OrbState; size?: 'fab' | 'md' | 'sm' }>(), {
  state: 'idle',
  size: 'md',
})
</script>

<template>
  <span
    class="sicala-orb"
    :class="[`sicala-orb--${size}`, `sicala-orb--${state}`]"
    :data-state="state"
    aria-hidden="true"
  >
    <span class="sicala-orb__nebula" />
    <span class="sicala-orb__glint" />
    <span class="sicala-orb__arc" />
  </span>
</template>

<style>
.sicala-orb {
  position: relative;
  display: inline-block;
  flex: none;
  overflow: hidden;
  border-radius: var(--r-round);
  background: var(--orb-core);
  box-shadow: 0 0 0 var(--hairline) var(--border2);
}
.sicala-orb--fab {
  width: var(--orb-fab);
  height: var(--orb-fab);
}
.sicala-orb--md {
  width: var(--orb-md);
  height: var(--orb-md);
}
.sicala-orb--sm {
  width: var(--orb-sm);
  height: var(--orb-sm);
}
.sicala-orb__nebula,
.sicala-orb__glint,
.sicala-orb__arc {
  position: absolute;
  inset: 0;
  border-radius: var(--r-round);
}
.sicala-orb__nebula {
  background:
    radial-gradient(circle at 30% 35%, var(--orb-red), transparent 55%),
    radial-gradient(circle at 70% 70%, var(--orb-blue), transparent 55%);
  animation: sicala-orb-breathe var(--orb-breathe) ease-in-out infinite;
}
.sicala-orb__glint {
  background: radial-gradient(circle at 32% 26%, var(--orb-glint), transparent 22%);
}
.sicala-orb__arc {
  border: var(--bw-accent) solid transparent;
}
.sicala-orb--thinking .sicala-orb__arc {
  border-top-color: var(--white);
  border-right-color: var(--red);
  animation: sicala-orb-spin var(--orb-spin) linear infinite;
}
.sicala-orb--responding .sicala-orb__arc {
  border-color: var(--red);
  animation: sicala-orb-breathe var(--orb-spin) ease-in-out infinite;
}
@keyframes sicala-orb-breathe {
  0%,
  100% {
    opacity: 0.75;
    transform: scale(0.96);
  }
  50% {
    opacity: 1;
    transform: scale(1.04);
  }
}
@keyframes sicala-orb-spin {
  to {
    transform: rotate(1turn);
  }
}
@media (prefers-reduced-motion: reduce) {
  .sicala-orb__nebula,
  .sicala-orb__arc {
    animation: none;
  }
}
</style>
