<script setup lang="ts">
import {
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuPortal,
  DropdownMenuRoot,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from 'reka-ui'
import type { Component } from 'vue'

import PmIcon from './PmIcon.vue'

/*
 * Dropdown menu (Reka UI: opens with Enter/Space/ArrowDown, arrow keys move, typeahead, Escape
 * closes and returns focus). The prototype's .pop look (lines 681-686). The trigger is a slot.
 */
export interface MenuItem {
  key: string
  label: string
  icon?: Component
  current?: boolean
  separatorBefore?: boolean
}

defineProps<{ items: MenuItem[]; heading?: string; align?: 'start' | 'end' }>()
const emit = defineEmits<{ select: [key: string] }>()
</script>

<template>
  <DropdownMenuRoot :modal="false">
    <DropdownMenuTrigger as-child>
      <slot name="trigger" />
    </DropdownMenuTrigger>
    <DropdownMenuPortal>
      <DropdownMenuContent class="pm-menu" :align="align ?? 'start'" :side-offset="6">
        <DropdownMenuLabel v-if="heading" class="pm-menu__heading">{{ heading }}</DropdownMenuLabel>
        <template v-for="item in items" :key="item.key">
          <DropdownMenuSeparator v-if="item.separatorBefore" class="pm-menu__separator" />
          <DropdownMenuItem
            class="pm-menu__item"
            :data-test="`menu-${item.key}`"
            :aria-current="item.current ? 'true' : undefined"
            @select="emit('select', item.key)"
          >
            <PmIcon v-if="item.icon" :icon="item.icon" size="sm" />
            <span>{{ item.label }}</span>
          </DropdownMenuItem>
        </template>
      </DropdownMenuContent>
    </DropdownMenuPortal>
  </DropdownMenuRoot>
</template>

<!--
  Not scoped (F5). Reka wraps the content in its own positioning element, and Vue puts the scope
  attribute on that wrapper, not on the element that carries .pm-menu, so scoped rules never matched
  and the open menu had no surface or layer. The pm-menu class names are unique to this component.
-->
<style>
.pm-menu {
  z-index: var(--z-dropdown);
  min-width: var(--sidebar-w);
  padding: var(--sp-2);
  /* CH-001 part 4: the raised surface, radius 10, the one overlay shadow. */
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card2);
  box-shadow: var(--shadow-pop);
}
.pm-menu__heading {
  padding: var(--sp-3) var(--sp-4) var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-xs);
  overflow-wrap: anywhere;
}
.pm-menu__item {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border-radius: var(--r);
  color: var(--text);
  font-size: var(--fs-md);
  cursor: pointer;
  outline: none;
}
.pm-menu__item[data-highlighted] {
  background: var(--border);
}
.pm-menu__item[aria-current='true'] {
  color: var(--red-text);
  font-weight: var(--fw-semibold);
}
.pm-menu__separator {
  height: var(--hairline);
  margin: var(--sp-2) 0;
  background: var(--border2);
}
</style>
