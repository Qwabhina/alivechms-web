import { describe, expect, it, vi } from 'vitest'
import router from '@/router'
import { activeSidebarPath, landingPath, sidebarItems } from '@/router/sidebar'

const session = vi.hoisted(() => ({
  initialized: true, isAuthenticated: true, hasPermission: (key: string) => key === 'reports.view',
}))
vi.mock('@/layouts/AppLayout.vue', () => ({ default: { template: '<router-view />' } }))
vi.mock('@/stores/auth.store', () => ({ useAuthStore: () => session }))

describe('Super Admin navigation', () => {
  it('contains unique canonical menu links in order', () => {
    const menu = sidebarItems(router, () => true)
    const links = menu.flatMap(item => item.children ?? [item])
    expect(links.map(item => item.to)).toEqual([
      '/dashboard', '/members', '/members/directory', '/families', '/people/visitors', '/people/milestones',
      '/groups', '/groups/volunteers', '/events', '/events/attendance',
      '/finance/contributions', '/finance/expenses', '/finance/approvals',
      '/finance/budgets', '/finance/pledges', '/reports/membership', '/reports/attendance', '/reports/finance',
      '/communications/messages', '/communications/templates', '/communications/history',
      '/resources/documents', '/resources/assets', '/resources/maintenance', '/resources/sermons',
      '/users', '/users/roles', '/admin/audit', '/settings',
      '/settings/branches', '/settings/fiscal-years', '/settings/lookups',
    ])
    for (const item of links) {
      const route = router.resolve(item.to!)
      expect(activeSidebarPath(router, route)).toBe(item.to)
    }
  })

  it('requires both expense access and review authority for the queue', () => {
    expect(sidebarItems(router, k => k === 'expenses.approve')).toEqual([])
    expect(sidebarItems(router, k => k.startsWith('expenses.'))[0]?.children?.map(i=>i.to))
      .toEqual(['/finance/expenses','/finance/approvals'])
  })

  it.each([['budgets.view','/finance/budgets'],['pledges.view','/finance/pledges'],['reports.income','/reports/finance'],['reports.variance','/reports/finance'],['reports.spending','/reports/finance'],['reports.giving','/reports/finance'],['reports.balance','/reports/finance']])(
    'isolates %s', (key,path) => expect(sidebarItems(router,k=>k===key).map(i=>i.to)).toEqual([path]),
  )

  it.each(['membership','attendance'])('gates the %s report independently', kind => {
    expect(sidebarItems(router, k=>k==='reports.'+kind).map(i=>i.to)).toEqual(['/reports/'+kind])
  })

  it.each([
    ['visitors.view', '/people/visitors'],
    ['milestones.view', '/people/milestones'],
    ['volunteers.view', '/groups/volunteers'],
    ['attendance.view', '/events/attendance'],
    ['communications.view', '/communications/messages'],
    ['templates.view', '/communications/templates'],
    ['communications.history', '/communications/history'],
    ['documents.view', '/resources/documents'],
    ['assets.view', '/resources/assets'],
    ['maintenance.view', '/resources/maintenance'],
    ['sermons.view', '/resources/sermons'],
  ])('isolates operational grant %s', (grant,path) => {
    expect(sidebarItems(router, k=>k===grant).map(i=>i.to)).toEqual([path])
  })

  it.each(['groups', 'families', 'events'])('preserves %s bookmarks', name => {
    const route = router.resolve('/' + name + '/directory')
    expect(route.name).toBe(name)
    expect(activeSidebarPath(router, route)).toBe('/' + name)
  })

  for (const path of ['/members', '/families', '/groups', '/events', '/finance/contributions', '/finance/expenses']) {
    it('keeps the directory active for ' + path, () => {
      for (const suffix of ['/create', '/1', '/1/edit']) {
        const route = router.resolve(path + suffix)
        expect(activeSidebarPath(router, route)).toBe(path === '/members' ? '/members/directory' : path)
      }
    })
  }

  it.each([['users.view','/users'], ['roles.view','/users/roles'], ['audit.view','/admin/audit']])(
    'isolates %s from the other administration links', (permission, path) => {
      expect(sidebarItems(router, k => k === permission).map(item => item.to)).toEqual([path])
    },
  )

  it.each([['branches','branches'],['fiscal_years','fiscal-years'],['reference_data','lookups']])(
    'isolates %s settings links', (module, path) => {
      expect(sidebarItems(router,k => k === module + '.view').map(i => i.to)).toEqual(['/settings/' + path])
      expect(sidebarItems(router,k => k === module + '.edit')).toEqual([])
    },
  )

  it('filters before grouping and never emits empty sections', () => {
    expect(sidebarItems(router, k => ['reports.view', 'roles.manage', 'contributions.view'].includes(k))).toEqual([])
    expect(sidebarItems(router, k => k === 'expenses.view')).toMatchObject([{ to: '/finance/expenses' }])
    expect(landingPath(router, k => k === 'members.view')).toBe('/members')
    expect(landingPath(router, k => k === 'reports.dashboard')).toBe('/dashboard')
  })

  it('ends denied dashboard navigation without a redirect loop', async () => {
    vi.spyOn(window, 'scrollTo').mockImplementation(() => {})
    await router.push('/dashboard')
    expect(router.currentRoute.value.path).toBe('/no-access')
    await router.push('/users')
    expect(router.currentRoute.value.path).toBe('/no-access')
    vi.restoreAllMocks()
  })
})
