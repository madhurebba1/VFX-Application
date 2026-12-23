<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Menu, X } from '@lucide/vue'
import SiteMark from '@/components/layout/SiteMark.vue'
import { dashboardNav, dashboardTitle } from '@/data/dashboardNav'
import { http } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const route = useRoute()
const router = useRouter()
const open = ref(false)

const items = computed(() => dashboardNav(auth.user?.accountType))
const title = computed(() => dashboardTitle(auth.user?.accountType))
const adminUrl = `${String(http.defaults.baseURL ?? 'http://127.0.0.1:8000').replace(/\/$/, '')}/admin`

function current(to: string) {
  if (to === '/dashboard') return route.path === '/dashboard'
  return route.path === to || route.path.startsWith(`${to}/`)
}

async function logout() {
  await auth.logout()
  ui.notify('Signed out.')
  void router.push('/login')
}
</script>

<template>
  <div class="min-h-screen bg-ink text-foam lg:grid lg:grid-cols-[260px_1fr]">
    <aside class="border-b border-line bg-panel lg:border-r lg:border-b-0">
      <div class="flex h-16 items-center justify-between px-4">
        <RouterLink to="/" aria-label="RebbaStudio home">
          <SiteMark />
        </RouterLink>
        <button type="button" class="grid size-10 place-items-center rounded-full border border-line lg:hidden" @click="open = !open">
          <X v-if="open" class="size-4" />
          <Menu v-else class="size-4" />
          <span class="sr-only">Dashboard menu</span>
        </button>
      </div>
      <div class="px-4 pb-4" :class="open ? 'block' : 'hidden lg:block'">
        <p class="px-3 text-xs font-semibold uppercase tracking-[0.16em] text-ice">{{ title }}</p>
        <p class="mt-1 truncate px-3 text-sm text-muted">{{ auth.user?.name }}</p>
        <nav class="mt-4 grid gap-1" aria-label="Dashboard">
          <RouterLink
            v-for="item in items"
            :key="item.to"
            :to="item.to"
            class="rounded-xl px-3 py-2 text-sm"
            :class="current(item.to) ? 'bg-card text-foam' : 'text-muted hover:bg-card hover:text-foam'"
            @click="open = false"
          >
            {{ item.label }}
          </RouterLink>
        </nav>
        <div class="mt-6 grid gap-2">
          <RouterLink to="/" class="rounded-xl px-3 py-2 text-sm text-muted hover:bg-card hover:text-foam">Public site</RouterLink>
          <a v-if="auth.user?.accountType === 'admin'" :href="adminUrl" class="rounded-xl px-3 py-2 text-sm text-muted hover:bg-card hover:text-foam">Filament admin</a>
          <button type="button" class="rounded-xl px-3 py-2 text-left text-sm text-muted hover:bg-card hover:text-foam" @click="logout">Log out</button>
        </div>
      </div>
    </aside>
    <div class="min-w-0">
      <p v-if="auth.user && !auth.user.emailVerified" class="border-b border-line bg-card px-4 py-3 text-sm text-muted">
        Verify your email before posting a project or sending a proposal.
      </p>
      <main id="content" class="px-4 py-8 sm:px-6 lg:px-8">
        <RouterView />
      </main>
    </div>
  </div>
</template>
