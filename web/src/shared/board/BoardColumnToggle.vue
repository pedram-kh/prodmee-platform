<script setup lang="ts">
import { ChevronsLeft, ChevronsRight } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

/*
 * The arrow in a board column's header (CH-011 X7): collapses the column to a narrow strip (its name
 * vertical, its count) or expands it. Its tooltip says "Collapse" or "Expand"; its accessible name
 * adds the column's name; `aria-expanded` and `aria-controls` tie it to the column's cards.
 */
defineProps<{ collapsed: boolean; name: string; controls: string }>()
defineEmits<{ toggle: [] }>()
const { t } = useI18n()
</script>

<template>
  <button
    type="button"
    class="col-toggle"
    :title="collapsed ? t('board.expand') : t('board.collapse')"
    :aria-label="collapsed ? t('board.expandNamed', { name }) : t('board.collapseNamed', { name })"
    :aria-expanded="!collapsed"
    :aria-controls="controls"
    @click="$emit('toggle')"
  >
    <ChevronsRight v-if="collapsed" :size="14" aria-hidden="true" />
    <ChevronsLeft v-else :size="14" aria-hidden="true" />
  </button>
</template>

<style scoped>
.col-toggle {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: var(--control-h-sm);
  height: var(--control-h-sm);
  padding: 0;
  border: 0;
  border-radius: var(--r);
  background: transparent;
  color: var(--text3);
  cursor: pointer;
  transition:
    background var(--t-fast),
    color var(--t-fast);
}
.col-toggle:hover {
  background: var(--card2);
  color: var(--text);
}
.col-toggle:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
