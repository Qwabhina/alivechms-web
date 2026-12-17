import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { usePublicSettingsStore } from '@/stores/publicSettings.store'

vi.mock('vue-router', () => ({ useRouter: () => ({}), useRoute: () => ({}) }))
vi.mock('@/stores/auth.store', () => ({ useAuthStore: () => ({}) }))
vi.mock('@/services/settings.service', () => ({ settingsService: {} }))

beforeEach(() => {
  setActivePinia(createPinia())
  vi.stubGlobal('matchMedia', () => ({ matches: true, addEventListener: vi.fn() }))
  localStorage.removeItem('ch-theme')
})
afterEach(() => {
  localStorage.removeItem('ch-theme')
  vi.unstubAllGlobals()
})

it('defaults to light even when the OS requests dark mode', async () => {
  const { useTheme } = await import('@/design-system/composables/useTheme')
  expect(useTheme().isDarkMode.value).toBe(false)
  expect(usePublicSettingsStore().theme).toBe('light')
})

it.each(['system', 'dark', 'light'] as const)('preserves explicit %s mode', mode => {
  usePublicSettingsStore().setTheme(mode)
  setActivePinia(createPinia())
  expect(usePublicSettingsStore().theme).toBe(mode)
})

it('focuses the actual username input and disables autocomplete', async () => {
  const { default: Login } = await import('@/views/auth/LoginView.vue')
  const { default: ChInput } = await import('@/design-system/components/core/ChInput.vue')
  vi.spyOn(usePublicSettingsStore(), 'loadSettings').mockResolvedValue(undefined)
  const slot = { template: '<div><slot /></div>' }
  const wrapper = mount(Login, {
    attachTo: document.body,
    global: { components: { ChInput }, stubs: {
      ChCard: slot, ChFormField: slot, ChButton: true, ChCheckbox: true, ChAlert: true,
    } },
  })
  try {
    const username = wrapper.get('input#login-userid')
    expect(username.attributes('autocomplete')).toBe('off')
    expect(document.activeElement).toBe(username.element)
  } finally {
    wrapper.unmount()
  }
})
