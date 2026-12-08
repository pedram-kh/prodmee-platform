<script setup lang="ts">
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue'
import { DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { Menu, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { RouterView, useRoute } from 'vue-router'

import { PmButton } from '@/shared/design-system'
import { pageHeaderTargetKey } from '@/shared/design-system/page-header'
import { useCompanyStore } from '@/shared/company/companyStore'
import NotificationBell from '@/shared/notifications/NotificationBell.vue'
import { useNotificationsStore } from '@/shared/notifications/notificationsStore'
import { useProfileStore } from '@/shared/profile/profileStore'
import SicalaLauncher from '@/shared/sicala/SicalaLauncher.vue'
import SicalaPanel from '@/shared/sicala/SicalaPanel.vue'
import { useSicalaStore } from '@/shared/sicala/sicalaStore'
import { useTaskCountsStore } from '@/doors/tasks/taskCountsStore'
import { useContentCountsStore } from '@/doors/content/contentCountsStore'
import { writerOf } from '@/doors/content/writer'
import { useAuthStore } from '@/shared/auth/authStore'
import { browserTimeZone } from '@/shared/profile/timeZone'
import SidebarContent from './SidebarContent.vue'
import { useIsPhone } from './useIsPhone'
import { useCurrentDoor } from './useDoors'

/*
 * The app shell (P1-03, D5; prototype body 1304-1311): a 248px sidebar and the main column, whose
 * 58px header bar holds the page's PmPageHeader. At phone width the sidebar is a modal drawer
 * opened by ☰ (focus trapped, Escape and the backdrop close it, focus returns to ☰).
 */
const HEADER_ID = 'shell-header-slot'
provide(pageHeaderTargetKey, HEADER_ID)

const { t } = useI18n()
const route = useRoute()
const company = useCompanyStore()
const profile = useProfileStore()
const notifications = useNotificationsStore()
const sicala = useSicalaStore()
const taskCounts = useTaskCountsStore()
const contentCounts = useContentCountsStore()
// CH-010 P3 = A: the person's time zone is filled from the browser the first time it is empty (once
// per load; a failure leaves it empty, and UTC is used, as My profile says).
const auth = useAuthStore()
let zoneFilled = false
watch(
  () => auth.user,
  (user) => {
    if (zoneFilled || !user || user.timeZone) return
    const zone = browserTimeZone()
    if (!zone) return
    zoneFilled = true
    void auth.updateMe({ timeZone: zone }).catch(() => undefined)
  },
  { immediate: true },
)
// CH-010 K6: the Tasks badge refreshes on the notifications poll (no timer of its own), for the
// company's own owners, admins and members only (externals have no tasks, T7).
const tasksShown = () => company.active !== null && company.active.role !== 'external'
// CH-012 (H2a): the company's Content counts only while its Content exists.
const companyContentShown = () => tasksShown() && company.active?.contentEnabled === true
// P4 run 2: the Content badges, refreshed the same way: the company's (its own people only, as the
// item) and the writer's (anyone with the persona).
const writerShown = () => writerOf(auth.user) !== null
function refreshContent(): void {
  if (companyContentShown()) void contentCounts.refreshCompany()
  if (writerShown()) void contentCounts.refreshWriter()
}
let stopTaskPoll: (() => void) | null = null
const isPhone = useIsPhone()
// P4: the company's Sícala in the Slate door (the producer's Content pages included); run 3 (P12, Q6):
// the writer's own Sícala on the Content door's pages, with its own conversations and no company.
const door = useCurrentDoor()
const sicalaDoor = computed<'slate' | 'content' | null>(() =>
  door.value === 'slate' ? 'slate' : door.value === 'content' && writerShown() ? 'content' : null,
)
watch(
  sicalaDoor,
  (next) => {
    if (next) sicala.setDoor(next)
  },
  { immediate: true },
)
const drawerOpen = ref(false)
const main = ref<HTMLElement | null>(null)

// Following a link closes the drawer.
watch(
  () => route.fullPath,
  () => (drawerOpen.value = false),
)
watch(isPhone, (phone) => {
  if (!phone) drawerOpen.value = false
})

// Sícala follows the chosen company: its status and conversations are per company (P1-06, D7).
watch(
  () => company.activeId,
  () => {
    sicala.reset()
    void sicala.loadStatus()
    taskCounts.reset()
    if (tasksShown()) void taskCounts.refresh()
    contentCounts.reset()
    if (companyContentShown()) void contentCounts.refreshCompany()
  },
)
watch(
  () => writerShown(),
  (shown) => {
    if (shown) void contentCounts.refreshWriter()
  },
)

onMounted(() => {
  void company.load()
  void sicala.loadStatus()
  // Your photo in the sidebar user row (P1-04, D8).
  void profile.load()
  // The unread count, polled while the tab is visible (P1-05, P8 = A).
  notifications.start()
  stopTaskPoll = notifications.onPoll(() => {
    if (tasksShown()) void taskCounts.refresh()
    refreshContent()
  })
})

onUnmounted(() => {
  stopTaskPoll?.()
  notifications.stop()
})

function skipToContent(): void {
  main.value?.focus()
}
</script>

<template>
  <div
    class="shell"
    :class="{ 'shell--fill': route.meta.fill === true, 'shell--form': route.meta.form === true }"
  >
    <a href="#content" class="shell__skip" data-test="skip-link" @click.prevent="skipToContent">{{
      t('shell.skipToContent')
    }}</a>

    <aside v-if="!isPhone" class="shell__sidebar" data-test="sidebar">
      <SidebarContent />
    </aside>

    <DialogRoot v-else v-model:open="drawerOpen">
      <DialogPortal>
        <DialogOverlay class="shell__backdrop" />
        <DialogContent class="shell__drawer" data-test="drawer" :aria-describedby="undefined">
          <DialogTitle class="visually-hidden">{{ t('shell.nav.label') }}</DialogTitle>
          <PmButton
            variant="ghost"
            size="sm"
            :icon="X"
            icon-only
            :label="t('shell.closeMenu')"
            class="shell__drawer-close"
            @click="drawerOpen = false"
          />
          <SidebarContent />
        </DialogContent>
      </DialogPortal>
    </DialogRoot>

    <!--
      CH-007 F9 (Pedram 2026-11-30, replacing P1-07 P13 = B): with Sícala open on desktop the page
      keeps its full width; the panel floats over it with the overlay shadow.
    -->
    <div class="shell__main" data-test="shell-main">
      <header class="shell__header">
        <PmButton
          v-if="isPhone"
          variant="secondary"
          size="sm"
          :icon="Menu"
          icon-only
          :label="t('shell.openMenu')"
          :aria-expanded="drawerOpen ? 'true' : 'false'"
          data-test="menu-button"
          @click="drawerOpen = true"
        />
        <div :id="HEADER_ID" class="shell__header-slot" />
        <!-- The bell, on every width (P1-05, P9 = A). -->
        <NotificationBell />
      </header>
      <main
        id="content"
        ref="main"
        class="shell__content"
        :class="{ 'shell__content--orb': sicala.available && sicalaDoor !== null }"
        tabindex="-1"
      >
        <RouterView />
      </main>
    </div>
    <!-- Sícala (P1-06, D11): only where it is on. -->
    <template v-if="sicala.available && sicalaDoor !== null">
      <SicalaLauncher />
      <SicalaPanel />
    </template>
  </div>
</template>

<style scoped>
.shell {
  display: flex;
  min-height: 100vh;
  background: var(--bg);
}
.shell__skip {
  position: absolute;
  top: var(--sp-3);
  left: var(--sp-3);
  z-index: var(--z-menu-button);
  padding: var(--sp-3) var(--sp-5);
  border-radius: var(--r);
  background: var(--red);
  color: var(--on-red);
  transform: translateY(-200%);
}
.shell__skip:focus {
  transform: none;
}
.shell__sidebar {
  position: sticky;
  top: 0;
  flex: none;
  /* CH-001 part 4: 280 wide, the sidebar's fill, a 1px right border, no shadow. */
  width: var(--sidebar-w);
  height: 100vh;
  border-right: var(--hairline) solid var(--border);
  background: var(--surface);
}
.shell__main {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}
.shell__header {
  position: sticky;
  top: 0;
  z-index: var(--z-sticky);
  display: flex;
  align-items: center;
  gap: var(--sp-5);
  /* CH-001 part 4: the top bar, 65 high on its own fill, a 1px bottom border, no shadow. */
  min-height: var(--topbar-h);
  padding: var(--sp-3) var(--page-gutter);
  border-bottom: var(--hairline) solid var(--border);
  background: var(--bg-topbar);
}
.shell__header-slot {
  display: flex;
  flex: 1;
  min-width: 0;
}
.shell__content {
  flex: 1;
  width: 100%;
  padding: var(--page-gutter);
  outline: none;
}
/*
 * CH-001 part 5: where Sícala's orb floats over the bottom right, a page can scroll its last row
 * clear of it (the project page's tabs made pages short enough that the orb sat on a form's button).
 */
.shell__content--orb {
  padding-bottom: calc(var(--orb-fab) + var(--orb-fab-gap) * 2);
}
.shell__backdrop {
  position: fixed;
  inset: 0;
  z-index: var(--z-backdrop);
  background: var(--scrim);
}
.shell__drawer {
  position: fixed;
  top: 0;
  bottom: 0;
  left: 0;
  z-index: var(--z-drawer);
  width: var(--drawer-w);
  border-right: var(--hairline) solid var(--border);
  background: var(--surface);
  box-shadow: var(--shadow-dialog);
}
.shell__drawer-close {
  position: absolute;
  top: var(--sp-4);
  right: var(--sp-3);
  z-index: var(--z-sticky);
}
/*
 * A page that fills the viewport (route meta `fill`; P2-01 walk F1, F2: the board). No max-width;
 * the main column is exactly the viewport's height and the page itself does not scroll: the page
 * scrolls inside its own areas. No bottom padding, so its bottom edge meets the viewport's.
 */
.shell--fill .shell__main {
  height: 100dvh;
}
.shell--fill .shell__content {
  display: flex;
  flex-direction: column;
  min-height: 0;
  max-width: none;
  overflow: hidden;
  padding-bottom: 0;
}
/*
 * CH-001 Pedram's look W1: every page fills the available width (DESIGN-SYSTEM.md §5, no centred
 * max-width column). A form page (route meta `form`: the Edit page, the settings forms) keeps its
 * readable width.
 */
.shell--form .shell__content {
  max-width: var(--content-w);
}
@media (max-width: 760px) {
  .shell__header {
    padding: var(--sp-3) var(--page-gutter-phone);
  }
  .shell__content {
    padding: var(--page-gutter-phone);
  }
  .shell__content--orb {
    padding-bottom: calc(var(--orb-fab) + var(--page-gutter-phone) * 2);
  }
  .shell--fill .shell__content {
    padding-bottom: 0;
  }
}
</style>
