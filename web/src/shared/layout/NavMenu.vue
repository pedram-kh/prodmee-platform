<script setup lang="ts">
import { computed } from 'vue'
import {
  BookOpen,
  Building2,
  ChartColumn,
  FileStack,
  ListOrdered,
  Flag,
  Inbox,
  Handshake,
  LayoutGrid,
  History,
  House,
  KanbanSquare,
  ListChecks,
  CalendarDays,
  Settings,
  ShieldCheck,
  Sparkles,
  UserRound,
  Users,
  UsersRound,
} from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { PmIcon } from '@/shared/design-system'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { useTaskCountsStore } from '@/doors/tasks/taskCountsStore'
import { useContentCountsStore } from '@/doors/content/contentCountsStore'
import { useCurrentDoor, useDoors } from './useDoors'

/*
 * Main navigation: only features that exist (D5). Team is for owners, admins and members of the
 * active company (externals do not see the member list, P1-02 P7).
 */
const { t } = useI18n()
const company = useCompanyStore()
const showTeam = computed(() => company.active !== null && company.active.role !== 'external')
// The Slate (P2-01, D10): for anyone with the Slate door (an active company membership). An
// external sees Projects only, with "no projects yet" until P2-02 (P7 = A); no board.
const doors = useDoors()
const showSlate = computed(() => doors.value.includes('slate') && company.active !== null)
const showBoard = computed(() => showSlate.value && company.active?.role !== 'external')
// CH-007 F4 (Pedram 2026-11-30): Board, Projects and Greenlight are one item, Slate, whose page has
// the tabs Board | List | Greenlight (SlateTabs.vue). It opens the Board, or the List for an
// external (who has no board, P2-01 P7 = A). A project's page and its edit page belong to it too
// (walk F4); the routes are flat, so the router's own active class does not cover them.
const route = useRoute()
// CH-010 P7 = A: Tasks and Calendar, after Slate; Tasks with my open tasks as a badge (refreshed on the notifications
// poll by the shell, K6). The company's own owners, admins and members only (T7).
const taskCounts = useTaskCountsStore()
const slateHome = computed(() => (showBoard.value ? '/slate' : '/projects'))
const inSlate = computed(() =>
  ['/slate', '/projects', '/greenlight'].some(
    (base) => route.path === base || route.path.startsWith(`${base}/`),
  ),
)
// P4: Content (Discover and a story's page) after Sales, for the company's own owners, admins and
// members (never an external: the item is hidden and the API refuses, Clearance Q5).
const inContent = computed(() => route.path === '/content' || route.path.startsWith('/content/'))
// P4 run 2: Content's badge counts the company's offers waiting for its answer; the Content door's
// Offers item counts the writer's (both refreshed on the notifications poll by the shell).
const contentCounts = useContentCountsStore()
const badge = (n: number) => (n > 99 ? '99+' : String(n))
// P4: the Content door (the writer's) has its own nav: My content (its stories, the editor) and
// My profile (prototype renderWriterSidebar, N5082–5104; Offers, Feed and Messages come later).
const door = useCurrentDoor()
const inOffers = computed(
  () => route.path === '/write/offers' || route.path.startsWith('/write/offers/'),
)
const inMyContent = computed(
  () =>
    route.path === '/write' ||
    (route.path.startsWith('/write/') && route.path !== '/write/profile' && !inOffers.value),
)
// The platform admin console (P1-07, D2): only for platform admins; the API is 404 for others.
const auth = useAuthStore()
const showAdmin = computed(() => auth.user?.platformRole === 'admin')
// P4 run 2 W3 (Pedram's run 1 walk): the console's six sections are items under an "Admin" heading
// (its tab row is gone). A section's item stays highlighted on its detail pages (P1-07 walk F6:
// a company's page is under Companies, a user's under Users, whatever link led there).
const adminItems = computed(() => [
  { to: '/admin/companies', label: t('admin.nav.companies'), icon: Building2, test: 'companies' },
  { to: '/admin/users', label: t('admin.nav.users'), icon: UsersRound, test: 'users' },
  { to: '/admin/usage', label: t('admin.nav.usage'), icon: ChartColumn, test: 'usage' },
  { to: '/admin/flags', label: t('admin.nav.flags'), icon: Flag, test: 'flags' },
  { to: '/admin/activity', label: t('admin.nav.activity'), icon: History, test: 'activity' },
  { to: '/admin/stories', label: t('admin.nav.stories'), icon: FileStack, test: 'stories' },
  // P4 run 3 (V4): the formats and genres writers choose from.
  {
    to: '/admin/content-lists',
    label: t('admin.nav.contentLists'),
    icon: ListOrdered,
    test: 'content-lists',
  },
])
const inAdmin = (to: string) => route.path === to || route.path.startsWith(`${to}/`)
// Company settings: owners and admins of the active company (P1-04, P15 = A).
const showSettings = computed(
  () => company.active?.role === 'owner' || company.active?.role === 'admin',
)
</script>

<template>
  <nav v-if="door === 'content'" class="nav" :aria-label="t('shell.nav.label')">
    <p class="nav__section" aria-hidden="true">{{ t('shell.nav.section') }}</p>
    <ul class="nav__list">
      <li>
        <RouterLink
          to="/write"
          class="nav__item"
          :class="{ 'nav__item--active': inMyContent }"
          active-class=""
          exact-active-class=""
          :aria-current="inMyContent ? 'page' : undefined"
          data-test="nav-my-content"
        >
          <PmIcon :icon="LayoutGrid" size="sm" />
          <span>{{ t('shell.nav.myContent') }}</span>
        </RouterLink>
      </li>
      <li>
        <RouterLink
          to="/write/offers"
          class="nav__item"
          :class="{ 'nav__item--active': inOffers }"
          active-class=""
          exact-active-class=""
          :aria-current="inOffers ? 'page' : undefined"
          data-test="nav-offers"
        >
          <PmIcon :icon="Inbox" size="sm" />
          <span>{{ t('shell.nav.offers') }}</span>
          <span
            v-if="contentCounts.writer > 0"
            class="nav__badge"
            data-test="nav-offers-badge"
            :aria-label="
              t('shell.nav.offersWaiting', { count: contentCounts.writer }, contentCounts.writer)
            "
            >{{ badge(contentCounts.writer) }}</span
          >
        </RouterLink>
      </li>
      <li>
        <RouterLink
          to="/write/profile"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-writer-profile"
        >
          <PmIcon :icon="UserRound" size="sm" />
          <span>{{ t('shell.nav.myProfile') }}</span>
        </RouterLink>
      </li>
    </ul>
  </nav>
  <nav v-else class="nav" :aria-label="t('shell.nav.label')">
    <p class="nav__section" aria-hidden="true">{{ t('shell.nav.section') }}</p>
    <ul class="nav__list">
      <li>
        <RouterLink
          to="/"
          class="nav__item"
          exact-active-class="nav__item--active"
          data-test="nav-home"
        >
          <PmIcon :icon="House" size="sm" />
          <span>{{ t('shell.nav.home') }}</span>
        </RouterLink>
      </li>
      <li v-if="showSlate">
        <RouterLink
          :to="slateHome"
          class="nav__item"
          :class="{ 'nav__item--active': inSlate }"
          active-class=""
          exact-active-class=""
          :aria-current="inSlate ? 'page' : undefined"
          data-test="nav-slate"
        >
          <PmIcon :icon="KanbanSquare" size="sm" />
          <span>{{ t('shell.nav.slate') }}</span>
        </RouterLink>
      </li>
      <li v-if="showBoard">
        <RouterLink
          to="/tasks"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-tasks"
        >
          <PmIcon :icon="ListChecks" size="sm" />
          <span>{{ t('shell.nav.tasks') }}</span>
          <span
            v-if="taskCounts.open > 0"
            class="nav__badge"
            data-test="nav-tasks-badge"
            :aria-label="t('shell.nav.tasksOpen', { count: taskCounts.open }, taskCounts.open)"
            >{{ taskCounts.open > 99 ? '99+' : taskCounts.open }}</span
          >
        </RouterLink>
      </li>
      <li v-if="showBoard">
        <RouterLink
          to="/calendar"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-calendar"
        >
          <PmIcon :icon="CalendarDays" size="sm" />
          <span>{{ t('shell.nav.calendar') }}</span>
        </RouterLink>
      </li>
      <li v-if="showBoard">
        <RouterLink
          to="/sales"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-sales"
        >
          <PmIcon :icon="Handshake" size="sm" />
          <span>{{ t('shell.nav.sales') }}</span>
        </RouterLink>
      </li>
      <li v-if="showBoard">
        <RouterLink
          to="/content"
          class="nav__item"
          :class="{ 'nav__item--active': inContent }"
          active-class=""
          exact-active-class=""
          :aria-current="inContent ? 'page' : undefined"
          data-test="nav-content"
        >
          <PmIcon :icon="BookOpen" size="sm" />
          <span>{{ t('shell.nav.content') }}</span>
          <span
            v-if="contentCounts.company > 0"
            class="nav__badge"
            data-test="nav-content-badge"
            :aria-label="
              t('shell.nav.offersWaiting', { count: contentCounts.company }, contentCounts.company)
            "
            >{{ badge(contentCounts.company) }}</span
          >
        </RouterLink>
      </li>
      <li v-if="showTeam">
        <RouterLink
          to="/members"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-team"
        >
          <PmIcon :icon="Users" size="sm" />
          <span>{{ t('shell.nav.team') }}</span>
        </RouterLink>
      </li>
      <li v-if="showSettings">
        <RouterLink
          to="/company/activity"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-activity"
        >
          <PmIcon :icon="History" size="sm" />
          <span>{{ t('shell.nav.activity') }}</span>
        </RouterLink>
      </li>
      <li v-if="showSettings">
        <RouterLink
          to="/company/sicala"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-sicala"
        >
          <PmIcon :icon="Sparkles" size="sm" />
          <span>{{ t('shell.nav.sicala') }}</span>
        </RouterLink>
      </li>
      <li>
        <RouterLink
          to="/profile"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-profile"
        >
          <PmIcon :icon="UserRound" size="sm" />
          <span>{{ t('shell.nav.myProfile') }}</span>
        </RouterLink>
      </li>
      <li v-if="showSettings">
        <RouterLink
          to="/company/settings"
          class="nav__item"
          active-class="nav__item--active"
          data-test="nav-settings"
        >
          <PmIcon :icon="Settings" size="sm" />
          <span>{{ t('shell.nav.settings') }}</span>
        </RouterLink>
      </li>
    </ul>
    <template v-if="showAdmin">
      <p id="nav-admin-heading" class="nav__section nav__section--admin" data-test="nav-admin">
        <PmIcon :icon="ShieldCheck" size="sm" />
        <span>{{ t('shell.nav.admin') }}</span>
      </p>
      <ul class="nav__list" aria-labelledby="nav-admin-heading" data-test="nav-admin-items">
        <li v-for="item in adminItems" :key="item.to">
          <RouterLink
            :to="item.to"
            class="nav__item"
            :class="{ 'nav__item--active': inAdmin(item.to) }"
            active-class=""
            exact-active-class=""
            :aria-current="inAdmin(item.to) ? 'page' : undefined"
            :data-test="`nav-admin-${item.test}`"
          >
            <PmIcon :icon="item.icon" size="sm" />
            <span>{{ item.label }}</span>
          </RouterLink>
        </li>
      </ul>
    </template>
  </nav>
</template>

<style scoped>
.nav__section {
  padding: var(--sp-5) var(--sp-5) var(--sp-2);
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
/* P4 run 2 W3: the Admin heading, with the shield the single Admin item had. */
.nav__section--admin {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
}
.nav__list {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  padding: 0 var(--sp-3);
  list-style: none;
}
/*
 * CH-001 part 4 (DESIGN-SYSTEM.md §6): 44 high, radius 8, a 20px icon and the label in secondary
 * text; hover on the raised fill; active: accent-subtle, a 1px accent border, label and icon in
 * accent-text.
 */
.nav__item {
  display: flex;
  align-items: center;
  gap: var(--sp-4);
  min-height: var(--nav-item-h);
  padding: 0 var(--sp-4);
  border: var(--hairline) solid transparent;
  border-radius: var(--r);
  color: var(--text2);
  font-size: var(--fs-md);
  font-weight: var(--fw-medium);
  text-decoration: none;
  transition:
    background var(--t-fast),
    color var(--t-fast);
}
.nav__item:hover {
  background: var(--card2);
  color: var(--text);
}
.nav__item :deep(.pm-icon) {
  width: var(--icon-lg);
  height: var(--icon-lg);
  color: currentcolor;
  transition: transform var(--t-fast) ease;
}
/* CH-001 icon hover (DESIGN-SYSTEM.md §8): the icon only grows, gently, no lift; the row and its
   label do not move. None under reduced motion. */
.nav__item:hover :deep(.pm-icon) {
  transform: var(--nav-icon-hover);
}
@media (prefers-reduced-motion: reduce) {
  .nav__item :deep(.pm-icon),
  .nav__item:hover :deep(.pm-icon) {
    transition: none;
    transform: none;
  }
}
/* CH-010 (DESIGN-SYSTEM.md §11): a nav item's count, a small pill at the row's end in the accent
   tint; the number in tabular figures. */
.nav__badge {
  min-width: var(--sp-6);
  margin-left: auto;
  padding: 0 var(--sp-2);
  border-radius: var(--r-pill);
  background: var(--red-glow2);
  color: var(--red-text);
  font-size: var(--fs-xs);
  font-weight: var(--fw-semibold);
  font-variant-numeric: tabular-nums;
  line-height: var(--lh-body);
  text-align: center;
}
.nav__item--active,
.nav__item--active:hover {
  border-color: var(--red-line);
  background: var(--red-glow2);
  color: var(--red-text);
}
</style>
