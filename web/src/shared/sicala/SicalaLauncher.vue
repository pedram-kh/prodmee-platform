<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import SicalaOrb from './SicalaOrb.vue'
import { useSicalaStore } from './sicalaStore'

/*
 * The floating orb that opens Sícala (P1-06; the prototype's #asstFab, CSS 914, markup 1313):
 * bottom right, above the page. A dot shows when a reply finished while the panel was closed.
 */
const { t } = useI18n()
const sicala = useSicalaStore()
</script>

<template>
  <button
    type="button"
    class="sicala-launcher"
    data-test="sicala-launcher"
    :aria-label="t('sicala.open')"
    @click="sicala.show()"
  >
    <SicalaOrb size="fab" :state="sicala.orb" />
    <span v-if="sicala.unseen" class="sicala-launcher__dot" data-test="sicala-unseen" />
  </button>
</template>

<style>
.sicala-launcher {
  position: fixed;
  right: var(--orb-fab-gap);
  bottom: var(--orb-fab-gap);
  z-index: var(--z-sticky);
  display: inline-flex;
  padding: 0;
  border: 0;
  border-radius: var(--r-round);
  background: transparent;
  box-shadow: var(--shadow-pop);
  cursor: pointer;
}
.sicala-launcher:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-launcher__dot {
  position: absolute;
  top: 0;
  right: 0;
  width: var(--sp-4);
  height: var(--sp-4);
  border: var(--bw) solid var(--bg);
  border-radius: var(--r-round);
  background: var(--red);
}
@media (max-width: 760px) {
  .sicala-launcher {
    right: var(--page-gutter-phone);
    bottom: var(--page-gutter-phone);
  }
}
</style>
