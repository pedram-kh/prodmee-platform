<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue'
import { ChevronDown } from '@lucide/vue'
import { useRoute } from 'vue-router'

import { PmIcon } from '@/shared/design-system'
import './nav.css'

/*
 * P4 walk fixes Z1 (Pedram, 2026-12-08): an expandable item of the main navigation. It looks like any
 * other item (its icon, its label, a chevron at the end) and opens or closes its sub-items, indented
 * under it. It opens by itself whenever the page is one of its sub-items' (or below one); the person's
 * own open or closed choice is remembered in this browser (localStorage; a refused storage only
 * forgets it). A button with aria-expanded and aria-controls: Enter and Space work as for any button.
 * A sub-item stays highlighted on its detail pages (P1-07 walk F6).
 */
export interface NavGroupItem {
  to: string
  label: string
  icon: Component
  test: string
}

const props = defineProps<{ id: string; label: string; icon: Component; items: NavGroupItem[] }>()
const route = useRoute()
const key = computed(() => `prodmee.nav.${props.id}.open`)

function remembered(): boolean {
  try {
    return localStorage.getItem(key.value) === '1'
  } catch {
    return false
  }
}
function remember(open: boolean): void {
  try {
    localStorage.setItem(key.value, open ? '1' : '0')
  } catch {
    // Storage refused (private mode, a full quota): the choice lasts this page only.
  }
}

const inItem = (to: string) => route.path === to || route.path.startsWith(`${to}/`)
const inside = computed(() => props.items.some((item) => inItem(item.to)))
const open = ref(remembered() || inside.value)
watch(inside, (now) => {
  if (now) open.value = true
})

function toggle(): void {
  open.value = !open.value
  remember(open.value)
}
</script>

<template>
  <li class="nav-group">
    <button
      type="button"
      class="nav__item nav-group__toggle"
      :class="{ 'nav-group__toggle--inside': inside }"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="`nav-${id}-items`"
      :data-test="`nav-${id}`"
      @click="toggle"
    >
      <PmIcon :icon="icon" size="sm" />
      <span>{{ label }}</span>
      <span
        class="nav-group__chevron"
        :class="{ 'nav-group__chevron--open': open }"
        aria-hidden="true"
        data-test="nav-group-chevron"
      >
        <PmIcon :icon="ChevronDown" size="sm" />
      </span>
    </button>
    <ul
      v-show="open"
      :id="`nav-${id}-items`"
      class="nav-group__items"
      :aria-label="label"
      :data-test="`nav-${id}-items`"
    >
      <li v-for="item in items" :key="item.to">
        <RouterLink
          :to="item.to"
          class="nav__item nav-group__item"
          :class="{ 'nav__item--active': inItem(item.to) }"
          active-class=""
          exact-active-class=""
          :aria-current="inItem(item.to) ? 'page' : undefined"
          :data-test="`nav-${id}-${item.test}`"
        >
          <PmIcon :icon="item.icon" size="sm" />
          <span>{{ item.label }}</span>
        </RouterLink>
      </li>
    </ul>
  </li>
</template>

<style scoped>
.nav-group__toggle {
  width: 100%;
  background: none;
  font: inherit;
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-align: left;
  cursor: pointer;
}
/* The page is one of its sections: the label in full text colour (the section itself is highlighted). */
.nav-group__toggle--inside {
  color: var(--text);
}
/* The chevron points right when closed and down when open; its own span turns, so the icon's
   hover growth (nav.css) does not undo the turn. */
.nav-group__chevron {
  display: inline-flex;
  margin-left: auto;
  transition: transform var(--t-fast) ease;
  transform: rotate(-90deg);
}
.nav-group__chevron--open {
  transform: rotate(0deg);
}
.nav-group__items {
  display: grid;
  gap: var(--sp-1);
  margin: var(--sp-1) 0 0;
  padding: 0 0 0 var(--sp-6);
  list-style: none;
}
@media (prefers-reduced-motion: reduce) {
  .nav-group__chevron {
    transition: none;
  }
}
</style>
