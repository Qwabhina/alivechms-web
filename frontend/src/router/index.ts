/**
 * @file router/index.ts
 * @description Application router with lazy-loaded views and auth guards.
 *
 * Route meta convention:
 *   requiresAuth: boolean  — route needs a valid session
 *   permission:   string   — required RBAC permission name
 *   title:        string   — human-readable page title (topbar + <title>)
 *   icon:         Component — Lucide icon component shown beside the title
 */

import { createRouter, createWebHashHistory } from 'vue-router'
import { reportGrants } from './financialReports'
import { registerGuards } from './guards'
import {
  LayoutDashboard,
  Users,
  UserCircle,
  Wallet,
  CalendarDays,
  Settings,
  UserCog,
  Shield,
  ScrollText,
  Building2,
  CalendarRange,
  ListTree,
} from '@lucide/vue'

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    /* ── Auth (public) ───────────────────────────────────────────── */
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/auth/LoginView.vue'),
      meta: { requiresAuth: false },
    },

    /* ── App shell (protected) ───────────────────────────────────── */
    {
      path: '/',
      component: () => import('@/layouts/AppLayout.vue'),
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          redirect: '/dashboard',
        },

        {
          path: 'no-access',
          name: 'no-access',
          component: () => import('@/views/auth/NoAccessView.vue'),
          meta: { title: 'Access' },
        },

        /* Dashboard */
        {
          path: 'dashboard',
          name: 'dashboard',
          component: () => import('@/views/dashboard/DashboardView.vue'),
          meta: {
            permission: 'reports.dashboard',
            title: 'Dashboard',
            icon: LayoutDashboard,
          },
        },

        /* Members */
        {
          path: 'members',
          name: 'members',
          component: () => import('@/views/members/MembersDashboardView.vue'),
          meta: {
            permission: 'members.view',
            title: 'Membership Overview',
            icon: Users,
          },
        },
        {
          path: 'members/directory',
          name: 'members-directory',
          component: () => import('@/views/members/MemberDirectoryView.vue'),
          meta: {
            permission: 'members.view',
            title: 'Members Directory',
            icon: Users,
          },
        },
        {
          path: 'members/create',
          name: 'members-create',
          component: () => import('@/views/members/MemberCreateView.vue'),
          meta: {
            sidebarParent: 'members-directory',
            permission: 'members.create',
            title: 'Add Member',
            icon: Users,
          },
        },
        {
          path: 'members/:id',
          name: 'members-detail',
          component: () => import('@/views/members/MemberDetailView.vue'),
          meta: {
            sidebarParent: 'members-directory',
            permission: 'members.view',
            title: 'Member Profile',
            icon: Users,
          },
        },
        {
          path: 'members/:id/edit',
          name: 'members-edit',
          component: () => import('@/views/members/MemberEditView.vue'),
          meta: {
            sidebarParent: 'members-directory',
            permission: 'members.edit',
            title: 'Edit Member',
            icon: Users,
          },
        },

        {
          path: 'people/visitors', name: 'ops-visitors',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'visitors' },
          meta: { permission: 'visitors.view', title: 'Visitors & Follow-up' },
        },
        {
          path: 'people/milestones', name: 'ops-milestones',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'milestones' },
          meta: { permission: 'milestones.view', title: 'Milestones' },
        },
        {
          path: 'groups/volunteers', name: 'ops-volunteers',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'volunteers' },
          meta: { permission: 'volunteers.view', title: 'Volunteers' },
        },
        {
          path: 'events/attendance', name: 'ops-attendance',
          component: () => import('@/views/operations/AttendanceView.vue'),
          props: { module: 'attendance' },
          meta: { permission: 'attendance.view', title: 'Attendance' },
        },
        {
          path: 'communications/messages', name: 'ops-messages',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'messages' },
          meta: { permission: 'communications.view', title: 'Messages' },
        },
        {
          path: 'communications/templates', name: 'ops-templates',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'templates' },
          meta: { permission: 'templates.view', title: 'Templates' },
        },
        {
          path: 'communications/history', name: 'ops-history',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'history' },
          meta: { permission: 'communications.history', title: 'Delivery History' },
        },
        {
          path: 'resources/documents', name: 'ops-documents',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'documents' },
          meta: { permission: 'documents.view', title: 'Documents' },
        },
        {
          path: 'resources/assets', name: 'ops-assets',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'assets' },
          meta: { permission: 'assets.view', title: 'Assets' },
        },
        {
          path: 'resources/maintenance', name: 'ops-maintenance',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'maintenance' },
          meta: { permission: 'maintenance.view', title: 'Maintenance' },
        },
        {
          path: 'resources/sermons', name: 'ops-sermons',
          component: () => import('@/views/operations/OperationsView.vue'),
          props: { module: 'sermons' },
          meta: { permission: 'sermons.view', title: 'Sermons' },
        },

        /* Users */
        {
          path: 'users',
          name: 'users',
          component: () => import('@/views/users/UserListView.vue'),
          meta: {
            permission: 'users.view',
            title: 'User Management',
            icon: UserCog,
          },
        },
        {
          path: 'admin/audit',
          name: 'audit',
          component: () => import('@/views/users/AuditLogView.vue'),
          meta: { permission: 'audit.view', title: 'Audit Logs', icon: ScrollText },
        },
        {
          path: 'users/roles',
          name: 'user-roles',
          component: () => import('@/views/users/UserRolesView.vue'),
          meta: {
            permission: 'roles.view',
            title: 'Roles & Permissions',
            icon: Shield,
          },
        },

        /* Families */
        {
          path: 'families',
          alias: 'families/directory',
          name: 'families',
          component: () => import('@/views/families/FamilyDirectoryView.vue'),
          meta: {
            permission: 'families.view',
            title: 'Families',
            icon: UserCircle,
          },
        },
        {
          path: 'families/create',
          name: 'families-create',
          component: () => import('@/views/families/FamilyCreateView.vue'),
          meta: {
            sidebarParent: 'families',
            permission: 'families.create',
            title: 'Add Family',
            icon: UserCircle,
          },
        },
        {
          path: 'families/:id',
          name: 'families-detail',
          component: () => import('@/views/families/FamilyDetailView.vue'),
          meta: {
            sidebarParent: 'families',
            permission: 'families.view',
            title: 'Family Profile',
            icon: UserCircle,
          },
        },
        {
          path: 'families/:id/edit',
          name: 'families-edit',
          component: () => import('@/views/families/FamilyEditView.vue'),
          meta: {
            sidebarParent: 'families',
            permission: 'families.edit',
            title: 'Edit Family',
            icon: UserCircle,
          },
        },

        /* Groups */
        {
          path: 'groups',
          alias: 'groups/directory',
          name: 'groups',
          component: () => import('@/views/groups/GroupDirectoryView.vue'),
          meta: {
            permission: 'groups.view',
            title: 'Group Directory',
            icon: Users,
          },
        },
        {
          path: 'groups/create',
          name: 'groups-create',
          component: () => import('@/views/groups/GroupCreateView.vue'),
          meta: {
            sidebarParent: 'groups',
            permission: 'groups.create',
            title: 'Create Group',
            icon: Users,
          },
        },
        {
          path: 'groups/:id',
          name: 'groups-detail',
          component: () => import('@/views/groups/GroupDetailView.vue'),
          meta: {
            sidebarParent: 'groups',
            permission: 'groups.view',
            title: 'Group Details',
            icon: Users,
          },
        },
        {
          path: 'groups/:id/edit',
          name: 'groups-edit',
          component: () => import('@/views/groups/GroupEditView.vue'),
          meta: {
            sidebarParent: 'groups',
            permission: 'groups.edit',
            title: 'Edit Group',
            icon: Users,
          },
        },

        /* Events */
        {
          path: 'events',
          alias: 'events/directory',
          name: 'events',
          component: () => import('@/views/events/EventDirectoryView.vue'),
          meta: {
            permission: 'events.view',
            title: 'Event Directory',
            icon: CalendarDays,
          },
        },
        {
          path: 'events/create',
          name: 'events-create',
          component: () => import('@/views/events/EventCreateView.vue'),
          meta: {
            sidebarParent: 'events',
            permission: 'events.create',
            title: 'Create Event',
            icon: CalendarDays,
          },
        },
        {
          path: 'events/:id',
          name: 'events-detail',
          component: () => import('@/views/events/EventDetailView.vue'),
          meta: {
            sidebarParent: 'events',
            permission: 'events.view',
            title: 'Event Details',
            icon: CalendarDays,
          },
        },
        {
          path: 'events/:id/edit',
          name: 'events-edit',
          component: () => import('@/views/events/EventEditView.vue'),
          meta: {
            sidebarParent: 'events',
            permission: 'events.edit',
            title: 'Edit Event',
            icon: CalendarDays,
          },
        },

        /* Finance — Contributions */
        {
          path: 'finance/contributions',
          name: 'contributions',
          component: () => import('@/views/finance/ContributionListView.vue'),
          meta: {
            permission: 'finances.view',
            title: 'Contributions',
            icon: Wallet,
          },
        },
        {
          path: 'finance/contributions/create',
          name: 'contributions-create',
          component: () => import('@/views/finance/ContributionCreateView.vue'),
          meta: {
            sidebarParent: 'contributions',
            permission: 'contributions.create',
            title: 'Record Contribution',
            icon: Wallet,
          },
        },
        {
          path: 'finance/contributions/:id',
          name: 'contributions-detail',
          component: () => import('@/views/finance/ContributionDetailView.vue'),
          meta: {
            sidebarParent: 'contributions',
            permission: 'finances.view',
            title: 'Contribution Details',
            icon: Wallet,
          },
        },
        {
          path: 'finance/contributions/:id/edit',
          name: 'contributions-edit',
          component: () => import('@/views/finance/ContributionEditView.vue'),
          meta: {
            sidebarParent: 'contributions',
            permission: 'contributions.edit',
            title: 'Edit Contribution',
            icon: Wallet,
          },
        },

        {
          path: 'finance/approvals', name: 'expense-approvals',
          component: () => import('@/views/finance/ExpenseListView.vue'),
          meta: { permission: 'expenses.approve', alsoRequires: 'expenses.view', title: 'Expense Approvals' },
        },
        {
          path: 'finance/budgets', name: 'budgets',
          component: () => import('@/views/finance/BudgetsView.vue'),
          meta: { permission: 'budgets.view', title: 'Budgets' },
        },
        {
          path: 'finance/pledges', name: 'pledges',
          component: () => import('@/views/finance/PledgesView.vue'),
          meta: { permission: 'pledges.view', title: 'Pledges & Payments' },
        },
        {
          path: 'reports/membership', name: 'membership-report',
          component: () => import('@/views/reports/AnalyticsView.vue'),
          props: { kind: 'membership' },
          meta: { permission: 'reports.membership', title: 'Membership Report' },
        },
        {
          path: 'reports/attendance', name: 'attendance-report',
          component: () => import('@/views/reports/AnalyticsView.vue'),
          props: { kind: 'attendance' },
          meta: { permission: 'reports.attendance', title: 'Attendance Report' },
        },
        {
          path: 'reports/finance', name: 'finance-reports',
          component: () => import('@/views/finance/ReportsView.vue'),
          meta: { anyPermission: reportGrants, title: 'Financial Reports' },
        },
        /* Finance — Expenses */
        {
          path: 'finance/expenses',
          name: 'expenses',
          component: () => import('@/views/finance/ExpenseListView.vue'),
          meta: {
            permission: 'expenses.view',
            title: 'Expenses',
            icon: Wallet,
          },
        },
        {
          path: 'finance/expenses/create',
          name: 'expenses-create',
          component: () => import('@/views/finance/ExpenseCreateView.vue'),
          meta: {
            sidebarParent: 'expenses',
            permission: 'expenses.create',
            title: 'Record Expense',
            icon: Wallet,
          },
        },
        {
          path: 'finance/expenses/:id',
          name: 'expenses-detail',
          component: () => import('@/views/finance/ExpenseDetailView.vue'),
          meta: {
            sidebarParent: 'expenses',
            permission: 'expenses.view',
            title: 'Expense Details',
            icon: Wallet,
          },
        },
        {
          path: 'finance/expenses/:id/edit',
          name: 'expenses-edit',
          component: () => import('@/views/finance/ExpenseEditView.vue'),
          meta: {
            sidebarParent: 'expenses',
            permission: 'expenses.edit', alsoRequires: 'expenses.view',
            title: 'Edit Expense',
            icon: Wallet,
          },
        },

        /* Settings */
        {
          path: 'settings/branches',
          name: 'branches',
          component: () => import('@/views/settings/ManagementView.vue'),
          props: { module: 'branches' },
          meta: { permission: 'branches.view', title: 'Branches', icon: Building2 },
        },
        {
          path: 'settings/fiscal-years',
          name: 'fiscal-years',
          component: () => import('@/views/settings/ManagementView.vue'),
          props: { module: 'fiscal_years' },
          meta: { permission: 'fiscal_years.view', title: 'Fiscal Years', icon: CalendarRange },
        },
        {
          path: 'settings/lookups',
          name: 'lookups',
          component: () => import('@/views/settings/ManagementView.vue'),
          props: { module: 'reference_data' },
          meta: { permission: 'reference_data.view', title: 'Reference Data', icon: ListTree },
        },
        {
          path: 'settings',
          name: 'settings',
          component: () => import('@/views/settings/GeneralSettingsView.vue'),
          meta: {
            permission: 'settings.view',
            title: 'General Settings',
            icon: Settings,
          },
        },
      ],
    },

    /* ── 404 catch-all ───────────────────────────────────────────── */
    {
      path: '/:pathMatch(.*)*',
      redirect: '/login',
    },
  ],
})

// Register navigation guards
registerGuards(router)

export default router

/* ── Route meta type augmentation ────────────────────────────────── */

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    permission?: string
    anyPermission?: string[]
    sidebarParent?: string
    /** Human-readable page name shown in the topbar and browser tab. */
    title?: string
    /** Lucide icon component rendered beside the title in the topbar. */
    icon?: Component
  }
}
