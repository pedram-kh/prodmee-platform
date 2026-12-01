import { createRouter, createWebHistory, type RouteRecordRaw, type Router } from 'vue-router'

import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** Only for signed-out visitors (the login page). */
    guestOnly?: boolean
    /** The page fills the viewport: full width and height, no page scroll (P2-01 walk F1, F2). */
    fill?: boolean
    /**
     * A form page: keeps a readable width (`--content-w`). Every other page fills the available
     * width (CH-001 Pedram's look W1, DESIGN-SYSTEM.md §5).
     */
    form?: boolean
  }
}

/**
 * The component gallery (P1-03, D8) exists only in development: the route is added only when
 * `gallery` is true, which defaults to import.meta.env.DEV, so the production build drops it.
 */
function galleryRoutes(gallery: boolean): RouteRecordRaw[] {
  // import.meta.env.DEV is a build-time constant: in production this returns before the dynamic
  // import, so the bundler removes the gallery chunk (smoke-web.sh checks dist/).
  if (!import.meta.env.DEV || !gallery) return []
  return [
    {
      path: '/_gallery',
      name: 'gallery',
      component: () => import('@/shared/design-system/gallery/GalleryPage.vue'),
      meta: { public: true },
    },
  ]
}

export function createAppRouter(options: { gallery?: boolean } = {}): Router {
  const gallery = options.gallery ?? import.meta.env.DEV
  const router = createRouter({
    history: createWebHistory(import.meta.env.BASE_URL),
    routes: [
      ...galleryRoutes(gallery),
      {
        // Signed-in pages render inside the app shell (P1-03, D5).
        path: '/',
        component: () => import('@/shared/layout/AppShell.vue'),
        children: [
          {
            path: '',
            name: 'home',
            component: () => import('@/shared/home/HomePage.vue'),
          },
          {
            path: 'members',
            name: 'members',
            component: () => import('@/shared/members/MembersPage.vue'),
            // CH-001 part 4: tables use the full width.
          },
          // Profiles and company settings (P1-04, D8).
          {
            path: 'profile',
            name: 'my-profile',
            component: () => import('@/shared/profile/MyProfilePage.vue'),
            meta: { form: true },
          },
          {
            path: 'people/:userId',
            name: 'person',
            component: () => import('@/shared/profile/ProfilePage.vue'),
          },
          {
            path: 'team/:memberId',
            name: 'member-profile',
            component: () => import('@/shared/profile/ProfilePage.vue'),
          },
          // Notifications and activity (P1-05, D10).
          {
            path: 'notifications',
            name: 'notifications',
            component: () => import('@/shared/notifications/NotificationsPage.vue'),
          },
          {
            path: 'settings/notifications',
            name: 'notification-settings',
            component: () => import('@/shared/notifications/NotificationPreferencesPage.vue'),
            meta: { form: true },
          },
          {
            path: 'company/activity',
            name: 'company-activity',
            component: () => import('@/shared/activity/CompanyActivityPage.vue'),
            // CH-001 part 4: tables use the full width.
          },
          {
            path: 'account/sign-ins',
            name: 'sign-ins',
            component: () => import('@/shared/activity/SignInsPage.vue'),
          },
          {
            path: 'account/security',
            name: 'security',
            component: () => import('@/shared/security/SecurityPage.vue'),
          },
          {
            path: 'company/settings',
            name: 'company-settings',
            component: () => import('@/shared/settings/CompanySettingsPage.vue'),
            meta: { form: true },
          },
          // The Slate (P2-01, D5, D6, P6 = A): the board, the list, a project's page and its edit page.
          {
            path: 'slate',
            name: 'slate-board',
            component: () => import('@/doors/slate/BoardPage.vue'),
            meta: { fill: true },
          },
          // CH-010 T2: the person's tasks across projects (board, list, the detail by ?task=).
          {
            path: 'tasks',
            name: 'tasks',
            component: () => import('@/doors/tasks/TasksPage.vue'),
            meta: { fill: true },
          },
          // CH-010 T5: the calendar (month, week, day; the agenda on phones; ?event= opens one).
          {
            path: 'calendar',
            name: 'calendar',
            component: () => import('@/doors/calendar/CalendarPage.vue'),
            meta: { fill: true },
          },
          // P2-04: sales, the pipeline and the buyers (the company's own people). Walk F2: it fills
          // the viewport as the Board does; the buyers and showcases tabs scroll inside.
          {
            path: 'sales',
            name: 'sales',
            component: () => import('@/doors/slate/SalesPage.vue'),
            meta: { fill: true },
          },
          {
            path: 'projects',
            name: 'projects',
            component: () => import('@/doors/slate/ProjectsListPage.vue'),
            // P2-05 walk F1: the list uses the Board's content width, so its filter bar fits one line.
          },
          {
            path: 'projects/:projectId',
            name: 'project',
            component: () => import('@/doors/slate/ProjectPage.vue'),
          },
          {
            path: 'projects/:projectId/edit',
            name: 'project-edit',
            component: () => import('@/doors/slate/ProjectEditPage.vue'),
            meta: { form: true },
          },
          // P3: the Greenlight page (P9 = A) and a pipeline on its own page, for approvers and
          // committee members who are not on the project (P4 = A, C1). Sícala's open_page names them.
          {
            path: 'greenlight',
            name: 'greenlight',
            component: () => import('@/doors/greenlight/GreenlightListPage.vue'),
          },
          {
            path: 'greenlight/:projectId',
            name: 'greenlight-pipeline',
            component: () => import('@/doors/greenlight/GreenlightPipelinePage.vue'),
          },
          // Sícala settings and usage (P1-06, D12): owners and admins.
          {
            path: 'company/sicala',
            name: 'company-sicala',
            component: () => import('@/shared/sicala/SicalaSettingsPage.vue'),
            meta: { form: true },
          },
          // The platform admin console (P1-07, D2): the API answers 404 for anyone else.
          { path: 'admin', redirect: '/admin/companies' },
          {
            path: 'admin/companies',
            name: 'admin-companies',
            component: () => import('@/shared/admin/AdminCompaniesPage.vue'),
          },
          {
            path: 'admin/companies/:companyId',
            name: 'admin-company',
            component: () => import('@/shared/admin/AdminCompanyPage.vue'),
          },
          {
            path: 'admin/users',
            name: 'admin-users',
            component: () => import('@/shared/admin/AdminUsersPage.vue'),
          },
          {
            path: 'admin/users/:userId',
            name: 'admin-user',
            component: () => import('@/shared/admin/AdminUserPage.vue'),
          },
          {
            path: 'admin/usage',
            name: 'admin-usage',
            component: () => import('@/shared/admin/AdminUsagePage.vue'),
          },
          {
            path: 'admin/flags',
            name: 'admin-flags',
            component: () => import('@/shared/admin/AdminFlagsPage.vue'),
          },
          {
            path: 'admin/activity',
            name: 'admin-activity',
            component: () => import('@/shared/admin/AdminActivityPage.vue'),
          },
        ],
      },
      {
        path: '/login',
        name: 'login',
        component: () => import('@/shared/auth/LoginPage.vue'),
        meta: { public: true, guestOnly: true },
      },
      {
        // Signed in only: the login redirect keeps ?token=… (P1-02, D9).
        path: '/invitations/accept',
        name: 'accept-invitation',
        component: () => import('@/shared/invitations/AcceptInvitationPage.vue'),
      },
      {
        path: '/status',
        name: 'status',
        component: () => import('@/shared/health/HealthPage.vue'),
        meta: { public: true },
      },
      // P2-04 (DA-T6): a client's page for a shared project, a showcase and a showcase's project,
      // outside the shell. Public: the guard
      // never loads the company store for it, and its requests carry no token (C3).
      {
        path: '/share/:token',
        name: 'public-share',
        component: () => import('@/public/PublicSharePage.vue'),
        meta: { public: true },
      },
      {
        path: '/s/:token',
        name: 'public-showcase',
        component: () => import('@/public/PublicShowcasePage.vue'),
        meta: { public: true },
      },
      {
        path: '/s/:token/:projectId',
        name: 'public-showcase-project',
        component: () => import('@/public/PublicSharePage.vue'),
        meta: { public: true },
      },
      { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
  })

  // Every page needs a signed-in user unless it is marked public (P1-01, D13).
  router.beforeEach(async (to) => {
    const auth = useAuthStore()
    if (auth.isSignedIn) await auth.loadMe()
    // CH-002 (TD-074): signed in means a token is stored. loadMe() forgets it on a 401 only; a check
    // that got no answer (status 0, 5xx) keeps it, so the person goes on signed in, is never sent to
    // Sign in for it, and the next navigation checks again. No retry here, so no loop.
    const signedIn = auth.isSignedIn

    if (!to.meta.public && !signedIn) {
      return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
    }
    if (to.meta.guestOnly && signedIn) {
      return { name: 'home' }
    }
    // P2-03 CI fix (4df9f1b): the company is chosen before a signed-in page mounts. A page sends its
    // company requests from its own onMounted, before the shell's; with no company stored (a link
    // opened in a fresh browser, then sign-in) they went out with no X-Company and were refused.
    if (signedIn && !to.meta.public) {
      const company = useCompanyStore()
      if (!company.loaded) await company.load()
    }
    return true
  })

  return router
}
