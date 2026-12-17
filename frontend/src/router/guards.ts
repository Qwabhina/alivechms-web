/**
 * @file router/guards.ts
 * @description Navigation guards for authentication and authorization.
 */

import { landingPath } from './sidebar'
import type { Router } from 'vue-router'
import { useAuthStore } from '@/stores/auth.store'

export function registerGuards(router: Router) {
  router.beforeEach(async (to) => {
    const auth = useAuthStore()

    // 1. Attempt session restore on first navigation (app boot)
    if (!auth.initialized) {
      await auth.tryRestoreSession()
    }

    // 2. Protected routes — must be authenticated
    if (to.meta.requiresAuth && !auth.isAuthenticated) {
      return {
        path: '/login',
      }
    }

    if (!auth.isAuthenticated) return

    const denied = (to.meta.anyPermission && !to.meta.anyPermission.some(key => auth.hasPermission(key))) || [to.meta.permission, to.meta.alsoRequires].some(key => key && !auth.hasPermission(String(key)))
    if (denied || to.name === 'login' || to.name === 'no-access') {
      const target = landingPath(router, auth.hasPermission)
      if (target !== to.path) return { path: target, replace: true }
    }
  })
}
