<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'

/*
 * Tabs with ARIA tab semantics (Reka UI: arrow keys, Home/End). CH-001 part 4: the underline style
 * (DESIGN-SYSTEM.md §6): the active tab in text-primary with a 2px accent line under it; an optional
 * count badge. Panels are slots named #<value>.
 * `fill` (P2-04 walk F2): the tabs take the rest of a page that fills the viewport, and the open
 * panel is a column that takes the height left under the tab row.
 * `#actions` (P2-04 re-walk G1): the page's add button on the tab row, right-aligned, in the same
 * place whichever tab is open; on a narrow screen it wraps under the tabs, still at the right.
 */
export interface Tab {
  value: string
  label: string
  /** CH-001 part 4: an optional count, shown as a badge after the label. */
  count?: number
}

const model = defineModel<string>({ required: true })
/*
 * `keepMounted` (CH-001 part 5): a panel stays mounted once rendered (hidden while another tab is
 * open), so what a person typed in it survives switching tabs.
 */
defineProps<{ tabs: Tab[]; label: string; fill?: boolean; keepMounted?: boolean }>()

// CH-001 part 5: when the row scrolls, the open tab is kept in view (Pedram's look W2: clear of the
// fade at the edge, so its label is never under it).
const bar = ref<HTMLElement | null>(null)
async function showOpen(): Promise<void> {
  await nextTick()
  const row = bar.value?.querySelector<HTMLElement>('[role="tablist"]')
  const open = row?.querySelector<HTMLElement>('[role="tab"][data-state="active"]')
  if (!row || !open || row.scrollWidth <= row.clientWidth) return
  const fade = parseFloat(getComputedStyle(row).getPropertyValue('--tabs-fade')) || 0
  const box = row.getBoundingClientRect()
  const tab = open.getBoundingClientRect()
  if (tab.left < box.left + fade) row.scrollLeft -= box.left + fade - tab.left
  else if (tab.right > box.right - fade) row.scrollLeft += tab.right - (box.right - fade)
}
watch(model, () => void showOpen().then(measure))

/*
 * CH-001 Pedram's look W2: no scrollbar is drawn on the tab row. When the tabs do not fit, the row
 * scrolls sideways and fades at each edge that cuts a tab (`cut` is where: start, end, both or none).
 */
const cutStart = ref(false)
const cutEnd = ref(false)
let list: HTMLElement | null = null
let resize: ResizeObserver | null = null
function measure(): void {
  if (!list) return
  const room = list.scrollWidth - list.clientWidth
  // Right to left, scrollLeft runs from 0 down to -room.
  const at = Math.abs(list.scrollLeft)
  cutStart.value = room > 1 && at > 1
  cutEnd.value = room > 1 && at < room - 1
}
onMounted(() => {
  list = bar.value?.querySelector<HTMLElement>('[role="tablist"]') ?? null
  list?.addEventListener('scroll', measure, { passive: true })
  if (list && typeof ResizeObserver !== 'undefined') {
    resize = new ResizeObserver(measure)
    resize.observe(list)
  }
  measure()
  void showOpen().then(measure)
})
onBeforeUnmount(() => {
  list?.removeEventListener('scroll', measure)
  resize?.disconnect()
})
</script>

<template>
  <TabsRoot v-model="model" class="pm-tabs" :class="{ 'pm-tabs--fill': fill }">
    <div ref="bar" class="pm-tabs__bar">
      <TabsList
        class="pm-tabs__list"
        :class="{ 'pm-tabs__list--cut-start': cutStart, 'pm-tabs__list--cut-end': cutEnd }"
        :aria-label="label"
        :data-cut="cutStart && cutEnd ? 'both' : cutStart ? 'start' : cutEnd ? 'end' : 'none'"
      >
        <TabsTrigger
          v-for="tab in tabs"
          :key="tab.value"
          :value="tab.value"
          class="pm-tabs__tab"
          :data-test="`tab-${tab.value}`"
        >
          {{ tab.label }}
          <span v-if="tab.count !== undefined" class="pm-tabs__count">{{ tab.count }}</span>
        </TabsTrigger>
      </TabsList>
      <div v-if="$slots.actions" class="pm-tabs__actions" data-test="tabs-actions">
        <slot name="actions" />
      </div>
    </div>
    <TabsContent
      v-for="tab in tabs"
      :key="tab.value"
      :value="tab.value"
      :force-mount="keepMounted || undefined"
      class="pm-tabs__panel"
      :data-test="`panel-${tab.value}`"
    >
      <slot :name="tab.value" />
    </TabsContent>
  </TabsRoot>
</template>

<style scoped>
.pm-tabs__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.pm-tabs__actions {
  display: flex;
  gap: var(--sp-3);
  margin-left: auto;
}
/*
 * One row; when the tabs do not fit, the row scrolls sideways (CH-001 part 5), never the page. No
 * scrollbar is drawn (Pedram's look W2): the cut edge fades instead (a mask reads only alpha, so any
 * opaque token works).
 */
.pm-tabs__list {
  display: inline-flex;
  min-width: 0;
  max-width: 100%;
  gap: var(--sp-6);
  overflow-x: auto;
  overflow-y: hidden;
  scrollbar-width: none;
  border-bottom: var(--hairline) solid var(--border);
}
.pm-tabs__list::-webkit-scrollbar {
  display: none;
}
.pm-tabs__list--cut-end {
  mask-image: linear-gradient(
    to right,
    var(--card) calc(100% - var(--tabs-fade)),
    transparent 100%
  );
}
.pm-tabs__list--cut-start {
  mask-image: linear-gradient(to right, transparent 0, var(--card) var(--tabs-fade));
}
.pm-tabs__list--cut-start.pm-tabs__list--cut-end {
  mask-image: linear-gradient(
    to right,
    transparent 0,
    var(--card) var(--tabs-fade),
    var(--card) calc(100% - var(--tabs-fade)),
    transparent 100%
  );
}
.pm-tabs__tab {
  display: inline-flex;
  flex: none;
  white-space: nowrap;
  align-items: center;
  gap: var(--sp-2);
  margin-bottom: calc(var(--hairline) * -1);
  padding: var(--sp-3) 0;
  border: 0;
  border-bottom: var(--bw-top-accent) solid transparent;
  background: transparent;
  color: var(--text2);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  cursor: pointer;
}
.pm-tabs__tab:hover {
  color: var(--text);
}
.pm-tabs__tab:focus-visible {
  border-radius: var(--r-sm);
  /* CH-001 part 5: drawn inside the tab, so the row's sideways scrolling does not clip it. */
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
.pm-tabs__tab[data-state='active'] {
  border-bottom-color: var(--red);
  color: var(--text);
}
.pm-tabs__count {
  padding: 0 var(--sp-2);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text2);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  font-variant-numeric: tabular-nums;
}
/*
 * CH-001 part 5: never wider than its column. A grid or flex parent would otherwise widen to the tab
 * row's full width (an item's least width is its content's), and the page would scroll sideways.
 */
.pm-tabs,
.pm-tabs__bar,
.pm-tabs__panel {
  min-width: 0;
}
.pm-tabs__panel {
  padding-top: var(--sp-6);
}
/* A kept-mounted panel that is not open (Reka marks it inactive; `hidden` is not set then). */
.pm-tabs .pm-tabs__panel[data-state='inactive'] {
  display: none;
}
.pm-tabs--fill {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  min-height: 0;
}
.pm-tabs--fill .pm-tabs__bar {
  flex: none;
}
/* Not the hidden panels: `display` here would override their `hidden` and share out the height. */
.pm-tabs--fill .pm-tabs__panel:not([hidden]):not([data-state='inactive']) {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  min-height: 0;
}
</style>
