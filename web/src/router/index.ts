import { createRouter, createWebHistory, type Router } from 'vue-router'

import { useAuthStore } from '@/shared/auth/authStore'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** Only for signed-out visitors (the login page). */
    guestOnly?: boolean
  }
}

export function createAppRouter(): Router {
  const router = createRouter({
    history: createWebHistory(import.meta.env.BASE_URL),
    routes: [
      {
        path: '/',
        name: 'home',
        component: () => import('@/shared/home/HomePage.vue'),
      },
      {
        path: '/login',
        name: 'login',
        component: () => import('@/shared/auth/LoginPage.vue'),
        meta: { public: true, guestOnly: true },
      },
      {
        path: '/members',
        name: 'members',
        component: () => import('@/shared/members/MembersPage.vue'),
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
      { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
  })

  // Every page needs a signed-in user unless it is marked public (P1-01, D13).
  router.beforeEach(async (to) => {
    const auth = useAuthStore()
    const user = auth.isSignedIn ? await auth.loadMe() : null

    if (!to.meta.public && !user) {
      return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
    }
    if (to.meta.guestOnly && user) {
      return { name: 'home' }
    }
    return true
  })

  return router
}
