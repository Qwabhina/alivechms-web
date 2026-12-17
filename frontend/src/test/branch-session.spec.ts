import { AxiosError, type AxiosResponse } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, expect, it } from 'vitest'
import http from '@/services/http'
import { useAuthStore } from '@/stores/auth.store'
import type { RefreshResponse } from '@/types/auth'

const originalAdapter = http.defaults.adapter

afterEach(() => {
  http.defaults.adapter = originalAdapter
  sessionStorage.removeItem('onechurch.branch')
})

it.each([2, 1])('updates permissions on silent refresh into branch %i', async (activeBranch) => {
  setActivePinia(createPinia())
  const auth = useAuthStore()
  const session: RefreshResponse = {
    access_token: 'initial', csrf_token: 'csrf', refresh_token: null,
    user: {
      MbrID: 2, UserID: 2, BranchID: 1, Username: 'operator',
      MbrFirstName: 'Test', MbrFamilyName: 'Operator', MbrEmailAddress: 'operator@example.invalid',
      MbrProfilePicture: null, MembershipStatus: 'Active', active_branch: 2,
      branch_options: { 1: 'Home', 2: 'Assigned' }, permissions: ['members.view', 'members.edit'],
    },
  }
  const writes: unknown[] = []
  http.defaults.adapter = async (config) => {
    const response: AxiosResponse = { config, data: null, status: 200, statusText: 'OK', headers: {} }
    if (config.url === 'auth/login') return { ...response, data: { data: session } }
    if (config.url === 'auth/refresh') {
      expect(config.headers.get('X-Branch-ID')).toBe('2')
      return {
        ...response,
        data: { data: {
          ...session,
          access_token: 'refreshed',
          user: { ...session.user, active_branch: activeBranch, permissions: ['members.view'] },
        } },
      }
    }
    writes.push(config.headers.get('X-Branch-ID'))
    if (writes.length === 1) {
      throw new AxiosError('Expired access token', undefined, config, undefined, { ...response, status: 401 })
    }
    return response
  }

  await expect(auth.login('operator', 'fixture')).resolves.toBe(true)
  const request = http.post('member/update/3', {})
  if (activeBranch === 2) await expect(request).resolves.toMatchObject({ status: 200 })
  else await expect(request).rejects.toMatchObject({ response: { status: 401 } })

  expect(writes).toEqual(activeBranch === 2 ? ['2', '2'] : ['2'])
  expect(auth.permissions).toEqual(['members.view'])
  expect(auth.user?.active_branch).toBe(activeBranch)
  expect(sessionStorage.getItem('onechurch.branch')).toBe(String(activeBranch))
})
