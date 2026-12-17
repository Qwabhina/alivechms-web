<script setup lang="ts">
/**
 * AppLayout — Authenticated application shell.
 * Uses the design system ChSidebar, ChSidebarItem, and ChTopbar
 * components exactly per their documented APIs.
 */
import { computed } from 'vue'
import { RouterView, useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth.store'
import { useUiStore } from '@/stores/ui.store'
import { ChSidebar, ChSidebarItem, ChModal, ChButton } from '@/design-system'
import { LogOut } from '@lucide/vue'
import { sidebarItems, activeSidebarPath } from '@/router/sidebar'

const auth = useAuthStore()
const ui = useUiStore()
const router = useRouter()
const route = useRoute()

/* ── Nav items ─────────────────────────────────────────────────────────── */
const navItems = computed(() => sidebarItems(router, auth.hasPermission))

/* ── Logout ────────────────────────────────────────────────────────────── */
async function handleLogout() {
  await auth.logout()
  router.push('/login')
}

import { confirmModal, confirm } from '@/design-system/composables/useConfirm'

/* ── Sidebar navigation handler ────────────────────────────────────────── */
async function handleNavigate(to: string) {
  if (to === '/logout') {
    ui.closeMobileSidebar()
    const ok = await confirm({
      title: 'Confirm Logout',
      message: 'Are you sure you want to sign out of your account?',
      confirmLabel: 'Logout',
      cancelLabel: 'Cancel',
    })
    if (ok) await handleLogout()
    return
  }

  router.push(to)
  ui.closeMobileSidebar()
}

function switchBranch(event: Event) {
  const id = (event.target as HTMLSelectElement).value
  if (!auth.user?.branch_options?.[id]) return
  sessionStorage.setItem('onechurch.branch', id)
  window.location.reload()
}

/* ── Topbar user object ─────────────────────────────────────────────────── */
import { normalizeProfileImage } from '@/utils/image'

const topbarUser = computed(() =>
  auth.user
    ? {
        name: auth.fullName || auth.user.Username,
        role: auth.user.MembershipStatus || undefined,
        avatar: normalizeProfileImage(auth.user.MbrProfilePicture) ?? undefined,
      }
    : undefined,
)

/* ── Current route for ChSidebarItem active state ──────────────────────── */
const currentRoute = computed(() => activeSidebarPath(router, route))
</script>

<template>
  <div class="app-layout" :class="{ 'app-layout--collapsed': ui.sidebarCollapsed }">

    <!-- ── Sidebar ────────────────────────────────────────────────────── -->
    <ChSidebar
      :nav-items="navItems"
      :current-route="currentRoute"
      :collapsed="ui.sidebarCollapsed"
      :mobile-open="ui.sidebarMobileOpen"
      brand-name="AliveChMS"
      @navigate="handleNavigate"
      @collapse-toggle="ui.toggleSidebar()"
      @mobile-close="ui.closeMobileSidebar()"
    >
      <template #footer>
        <label v-if="auth.user?.active_branch && !ui.sidebarCollapsed" style="display:grid;gap:4px;padding:12px">
          Branch
          <select :value="auth.user.active_branch" @change="switchBranch" style="width:100%;padding:6px;color:var(--ch-color-text);background:var(--ch-color-surface)">
            <option v-for="(name, id) in auth.user.branch_options" :key="id" :value="id">{{ name }}</option>
          </select>
        </label>
        <ChSidebarItem
          :item="{ label: 'Logout', to: '/logout', icon: LogOut }"
          :current-route="currentRoute"
          :collapsed="ui.sidebarCollapsed"
          class="ch-sidebar-item--logout"
          @navigate="handleNavigate"
        />
      </template>
    </ChSidebar>

    <!-- ── Main content area ───────────────────────────────────────────── -->
    <div class="app-main">

      <!-- ChTopbar — the #title slot renders a lean icon + label only.
           Full ChPageHeader (with subtitle, actions, etc.) lives in each view. -->
      <ChTopbar
        :user="topbarUser"
        :sidebar-collapsed="ui.sidebarCollapsed"
        @menu-click="ui.toggleSidebar()"
      >
        <template #title>
          <div v-if="route.meta.title" class="topbar-page-title">
            <component
              :is="route.meta.icon"
              v-if="route.meta.icon"
              :size="18"
              class="topbar-page-title__icon"
              aria-hidden="true"
            />
            <span class="topbar-page-title__text">{{ route.meta.title }}</span>
          </div>
        </template>
      </ChTopbar>

      <!-- Page content — each view owns its own ChPageHeader -->
      <main class="app-content">
        <RouterView />
      </main>

      <!-- Shared confirm modal instance -->
      <ChModal
        v-model:open="confirmModal.isOpen.value"
        :title="confirmModal.data.value?.title ?? 'Confirm'"
        size="sm"
      >
        <p>{{ confirmModal.data.value?.message }}</p>
        <template #footer>
          <ChButton variant="ghost" @click="confirmModal.close(false)">
            {{ confirmModal.data.value?.cancelLabel ?? 'Cancel' }}
          </ChButton>
          <ChButton variant="danger" @click="confirmModal.close(true)">
            {{ confirmModal.data.value?.confirmLabel ?? 'Confirm' }}
          </ChButton>
        </template>
      </ChModal>
    </div>
  </div>
</template>

<style scoped>
/* ── Shell layout ─────────────────────────────────────────────────────── */
.app-layout {
  display: flex;
  min-height: 100vh;
}

.app-main {
  flex: 1;
  margin-left: 240px; /* matches .ch-sidebar width */
  display: flex;
  flex-direction: column;
  min-height: 100vh;
  transition: margin-left var(--ch-duration-slow) var(--ch-ease-out);
  min-width: 0;
  background-color: var(--ch-color-bg);
}

.app-layout--collapsed .app-main {
  margin-left: 64px; /* matches .ch-sidebar--collapsed width */
}

.app-content {
  flex: 1;
  padding: clamp(1rem, 2.3vw, 2.25rem);
}

/* ── Topbar title — icon + text, no ChPageHeader chrome ──────────────── */
.topbar-page-title {
  display: flex;
  align-items: center;
  gap: var(--ch-space-2);
}

.topbar-page-title__icon {
  color: var(--ch-color-text-muted);
  flex-shrink: 0;
}

.topbar-page-title__text {
  letter-spacing: -.025em;
  font-size: var(--ch-text-lg);
  font-weight: var(--ch-font-semibold);
  color: var(--ch-color-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ── Logout button ───────────────────────────────────────────────────── */
.ch-sidebar-item--logout {
  color: var(--ch-color-danger) !important;
  width: 100%;
}

.ch-sidebar-item--logout:hover {
  background-color: var(--ch-color-danger-bg) !important;
  color: var(--ch-color-danger) !important;
}

/* ── Mobile ───────────────────────────────────────────────────────────── */
@media (max-width: 768px) {
  .app-main {
    margin-left: 0 !important;
  }
}
</style>
