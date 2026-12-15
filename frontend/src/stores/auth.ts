import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import type { DemoUser } from '@/types'
import { readSession, readStored } from '@/utils/validate'

const USER_KEY = 'rebbastudio.user'
const SESSION_KEY = 'rebbastudio.session'
const DIRECTORY_KEY = 'rebbastudio.directory'

export const useAuthStore = defineStore('auth', () => {
  const directory = ref<Record<string, DemoUser>>(readStored(DIRECTORY_KEY, {}))
  const remembered = ref<DemoUser | null>(readStored<DemoUser | null>(USER_KEY, null))
  const sessionUser = ref<DemoUser | null>(readSession<DemoUser | null>(SESSION_KEY, null))
  const user = ref<DemoUser | null>(remembered.value ?? sessionUser.value)

  const isSignedIn = computed(() => user.value !== null)

  function persistDirectory() {
    localStorage.setItem(DIRECTORY_KEY, JSON.stringify(directory.value))
  }

  function login(next: DemoUser, remember: boolean) {
    user.value = next
    if (remember) {
      localStorage.setItem(USER_KEY, JSON.stringify(next))
      sessionStorage.removeItem(SESSION_KEY)
    } else {
      sessionStorage.setItem(SESSION_KEY, JSON.stringify(next))
      localStorage.removeItem(USER_KEY)
    }
  }

  function signIn(email: string, remember: boolean): { user: DemoUser; restored: boolean } {
    const key = email.trim().toLowerCase()
    const existing = directory.value[key]
    const restored = Boolean(existing)
    const next: DemoUser = existing ?? {
      name: email.split('@')[0]?.replace(/[._-]+/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()) || 'Member',
      email: key,
      accountType: 'production',
      capabilities: ['hire'],
      organization: 'Independent production',
      title: 'Producer',
    }
    login(next, remember)
    return { user: next, restored }
  }

  function register(next: DemoUser, remember: boolean) {
    directory.value[next.email.toLowerCase()] = next
    persistDirectory()
    login(next, remember)
  }

  function logout() {
    user.value = null
    localStorage.removeItem(USER_KEY)
    sessionStorage.removeItem(SESSION_KEY)
  }

  return { user, isSignedIn, signIn, register, logout }
})
