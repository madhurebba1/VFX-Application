import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { apiStatus, clearToken, http, readToken, storeToken } from '@/services/http'
import { mapUser } from '@/services/mapApi'
import type { DemoUser } from '@/types'

const USER_KEY = 'rebbastudio.user'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<DemoUser | null>(readUser())
  const ready = ref(false)
  let hydration: Promise<void> | null = null

  const isSignedIn = computed(() => user.value !== null)
  const canHire = computed(() => user.value?.capabilities.includes('hire') ?? false)
  const canProvide = computed(() => user.value?.capabilities.includes('provide') ?? false)

  function rememberUser(next: DemoUser | null, persist: boolean) {
    user.value = next
    if (!next || !persist) {
      localStorage.removeItem(USER_KEY)
      return
    }
    localStorage.setItem(USER_KEY, JSON.stringify(next))
  }

  function acceptSession(next: DemoUser, remember: boolean) {
    rememberUser(next, remember)
    ready.value = true
    hydration = Promise.resolve()
  }

  async function login(email: string, password: string, remember: boolean) {
    const response = await http.post<{ data: { token: string; user: Parameters<typeof mapUser>[0] } }>('/api/v1/auth/login', {
      email,
      password,
    })
    storeToken(response.data.data.token, remember)
    const next = mapUser(response.data.data.user)
    acceptSession(next, remember)
    return next
  }

  async function register(payload: {
    name: string
    email: string
    password: string
    password_confirmation: string
    account_type: string
    organization_name?: string
    title?: string
    location?: string
    discipline?: string
    team_size?: number
    website?: string
    can_hire: boolean
    can_provide_services: boolean
  }, remember: boolean) {
    const response = await http.post<{ data: { token: string; user: Parameters<typeof mapUser>[0] } }>('/api/v1/auth/register', payload)
    storeToken(response.data.data.token, remember)
    const next = mapUser(response.data.data.user)
    acceptSession(next, remember)
    return next
  }

  async function logout() {
    try {
      if (readToken()) await http.post('/api/v1/auth/logout')
    } catch {
      // The local session still ends when the token is discarded.
    }
    clearToken()
    rememberUser(null, false)
    hydration = null
    ready.value = false
  }

  async function refresh() {
    if (!readToken()) return null
    const response = await http.get<{ data: Parameters<typeof mapUser>[0] }>('/api/v1/auth/user')
    const next = mapUser(response.data.data)
    rememberUser(next, localStorage.getItem('rebbastudio.token') !== null)
    return next
  }

  async function resendVerification() {
    await http.post('/api/v1/auth/email/verification-notification')
  }

  async function hydrate() {
    if (!hydration) {
      hydration = (async () => {
        if (!readToken()) {
          ready.value = true
          return
        }
        try {
          const response = await http.get<{ data: Parameters<typeof mapUser>[0] }>('/api/v1/auth/user')
          rememberUser(mapUser(response.data.data), localStorage.getItem('rebbastudio.token') !== null)
        } catch (cause) {
          if (apiStatus(cause) === 401) {
            clearToken()
            rememberUser(null, false)
          } else {
            const cached = readUser()
            if (cached) rememberUser(cached, localStorage.getItem('rebbastudio.token') !== null)
          }
        } finally {
          ready.value = true
        }
      })()
    }
    await hydration
  }

  return { user, ready, isSignedIn, canHire, canProvide, login, register, logout, refresh, resendVerification, hydrate }
})

function readUser(): DemoUser | null {
  const raw = localStorage.getItem(USER_KEY)
  if (!raw) return null
  try {
    const parsed = JSON.parse(raw) as DemoUser
    if (!parsed?.email || !parsed.id) return null
    return parsed
  } catch {
    return null
  }
}
