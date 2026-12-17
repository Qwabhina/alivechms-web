import type { Router, RouteLocationResolved } from 'vue-router'
import type { NavItem } from '@/design-system'
import {
  UserPlus, Award, HeartHandshake, Mail, FileText, History, Files, Package, Wrench, Mic,
  ChartColumn, ClipboardCheck, Calculator, HandCoins, Gauge, UsersRound, Users, Contact, Home, CalendarDays, Wallet,
  PiggyBank, Receipt, UserCog, Shield, Settings, ScrollText, Building2, CalendarRange, ListTree,
} from '@lucide/vue'

type Link = { name: string; label: string; icon: NavItem['icon'] }
type Section = { label: string; icon: NavItem['icon']; links: Link[] }

const sections: Section[] = [
  { label: 'Dashboard', icon: Gauge, links: [
    { name: 'dashboard', label: 'Dashboard', icon: Gauge },
  ] },
  { label: 'People', icon: UsersRound, links: [
    { name: 'members', label: 'Membership Overview', icon: Users },
    { name: 'members-directory', label: 'Member Directory', icon: Contact },
    { name: 'families', label: 'Families', icon: Home },
    { name: 'ops-visitors', label: 'Visitors & Follow-up', icon: UserPlus },
    { name: 'ops-milestones', label: 'Milestones', icon: Award },
  ] },
  { label: 'Groups & Volunteers', icon: UsersRound, links: [
    { name: 'groups', label: 'Group Directory', icon: UsersRound },
    { name: 'ops-volunteers', label: 'Volunteers', icon: HeartHandshake },
  ] },
  { label: 'Events & Attendance', icon: CalendarDays, links: [
    { name: 'events', label: 'Event Directory', icon: CalendarDays },
    { name: 'ops-attendance', label: 'Attendance', icon: ClipboardCheck },
  ] },
  { label: 'Finance', icon: Wallet, links: [
    { name: 'contributions', label: 'Contributions', icon: PiggyBank },
    { name: 'expenses', label: 'Expenses', icon: Receipt },
    { name: 'expense-approvals', label: 'Expense Approvals', icon: ClipboardCheck },
    { name: 'budgets', label: 'Budgets', icon: Calculator },
    { name: 'pledges', label: 'Pledges & Payments', icon: HandCoins },
  ] },
  { label: 'Reports', icon: ChartColumn, links: [
    { name: 'membership-report', label: 'Membership Report', icon: UsersRound },
    { name: 'attendance-report', label: 'Attendance Report', icon: CalendarDays },
    { name: 'finance-reports', label: 'Financial Reports', icon: ChartColumn },
  ] },
  { label: 'Communications', icon: Mail, links: [
    { name: 'ops-messages', label: 'Messages', icon: Mail },
    { name: 'ops-templates', label: 'Templates', icon: FileText },
    { name: 'ops-history', label: 'Delivery History', icon: History },
  ] },
  { label: 'Resources', icon: Files, links: [
    { name: 'ops-documents', label: 'Documents', icon: Files },
    { name: 'ops-assets', label: 'Assets', icon: Package },
    { name: 'ops-maintenance', label: 'Maintenance', icon: Wrench },
    { name: 'ops-sermons', label: 'Sermons', icon: Mic },
  ] },
  { label: 'Administration', icon: UserCog, links: [
    { name: 'users', label: 'System Users', icon: UserCog },
    { name: 'user-roles', label: 'Roles & Permissions', icon: Shield },
    { name: 'audit', label: 'Audit Logs', icon: ScrollText },
  ] },
  { label: 'Settings', icon: Settings, links: [
    { name: 'settings', label: 'General Settings', icon: Settings },
    { name: 'branches', label: 'Branches', icon: Building2 },
    { name: 'fiscal-years', label: 'Fiscal Years', icon: CalendarRange },
    { name: 'lookups', label: 'Reference Data', icon: ListTree },
  ] },
]

// The router owns paths and access requirements, including the landing order.
export function sidebarItems(router: Router, allowed: (permission: string) => boolean): NavItem[] {
  const items: NavItem[] = []
  for (const { label, icon, links } of sections) {
    const children: NavItem[] = []
    for (const link of links) {
      const { path, meta } = router.resolve({ name: link.name })
      if ((meta.anyPermission?.some(allowed) || (meta.permission && allowed(meta.permission))) && (!meta.alsoRequires || allowed(String(meta.alsoRequires)))) {
        children.push({ label: link.label, icon: link.icon, to: path })
      }
    }
    if (children.length === 1) items.push(children[0]!)
    else if (children.length > 1) items.push({ label, icon, children })
  }
  return items
}

export function activeSidebarPath(router: Router, route: Pick<RouteLocationResolved, 'name' | 'meta' | 'path'>) {
  const name = route.meta.sidebarParent ?? route.name
  return name ? router.resolve({ name }).path : route.path
}

export function landingPath(router: Router, allowed: (permission: string) => boolean) {
  const first = sidebarItems(router, allowed)[0]
  return first?.to ?? first?.children?.[0]?.to ?? '/no-access'
}
