<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { LogOut, Menu, Plus, X } from '@lucide/vue'
import SiteMark from '@/components/layout/SiteMark.vue'
import { primaryNav } from '@/data/navigation'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const menuOpen = ref(false)
const accountOpen = ref(false)
const accountRef = ref<HTMLElement | null>(null)

const initials = computed(() => {
  const name = auth.user?.name ?? ''
  return name.split(' ').slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('') || 'RS'
})

function current(to: string, exact: boolean) {
  if (exact) return route.path === to
  return route.path === to || route.path.startsWith(`${to}/`)
}

function closeMenus() {
  menuOpen.value = false
  accountOpen.value = false
}

function logout() {
  auth.logout()
  closeMenus()
  ui.notify('Signed out of this preview.')
  if (route.path === '/post-project') return
  void router.push('/')
}

function onDocumentClick(event: MouseEvent) {
  if (!accountRef.value?.contains(event.target as Node)) accountOpen.value = false
}

watch(() => route.fullPath, closeMenus)
watch(menuOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

onMounted(() => document.addEventListener('click', onDocumentClick))
onUnmounted(() => {
  document.removeEventListener('click', onDocumentClick)
  document.body.style.overflow = ''
})
</script>

<template>
  <header class="sticky top-0 z-50 border-b border-line bg-ink/90 backdrop-blur-xl">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-4 focus:z-[90] focus:rounded-full focus:bg-brand focus:px-4 focus:py-2">
      Skip to content
    </a>
    <div class="mx-auto flex h-16 w-full max-w-7xl items-center gap-4 px-4 sm:px-6 lg:px-8">
      <RouterLink to="/" class="shrink-0" aria-label="RebbaStudio home" @click="closeMenus">
        <SiteMark />
      </RouterLink>

      <nav class="ml-4 hidden items-center gap-1 xl:flex" aria-label="Primary">
        <RouterLink
          v-for="item in primaryNav"
          :key="item.to"
          :to="item.to"
          class="relative px-2.5 py-2 text-[13px] font-medium whitespace-nowrap transition hover:text-foam"
          :class="current(item.to, item.exact) ? 'text-foam' : 'text-muted'"
          :aria-current="current(item.to, item.exact) ? 'page' : undefined"
        >
          {{ item.label }}
          <span v-if="current(item.to, item.exact)" class="absolute right-2 bottom-1 left-2 h-px bg-brand" />
        </RouterLink>
      </nav>

      <div class="ml-auto hidden items-center gap-2 xl:flex">
        <template v-if="auth.user">
          <div ref="accountRef" class="relative">
            <button
              type="button"
              class="inline-flex h-11 items-center gap-2 rounded-full border border-line px-3 text-sm font-medium"
              :aria-expanded="accountOpen"
              @click.stop="accountOpen = !accountOpen"
            >
              <span class="grid size-7 place-items-center rounded-full bg-brand text-xs font-semibold text-white">{{ initials }}</span>
              <span class="max-w-32 truncate">{{ auth.user.name }}</span>
            </button>
            <div v-if="accountOpen" class="absolute right-0 mt-2 w-56 rounded-2xl border border-line bg-panel p-2 shadow-2xl">
              <p class="px-3 py-2 text-xs text-muted">{{ auth.user.organization }}</p>
              <RouterLink to="/post-project" class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-card" @click="closeMenus">
                <Plus class="size-4" />
                Post a Project
              </RouterLink>
              <button type="button" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm hover:bg-card" @click="logout">
                <LogOut class="size-4" />
                Log out
              </button>
            </div>
          </div>
        </template>
        <template v-else>
          <RouterLink to="/login" class="inline-flex h-11 items-center px-3 text-sm font-semibold text-muted hover:text-foam">Login</RouterLink>
          <RouterLink to="/register?type=freelancer&capability=provide" class="inline-flex h-11 items-center rounded-full border border-line px-4 text-sm font-semibold hover:border-zinc-500">
            Join as Talent
          </RouterLink>
        </template>
        <RouterLink to="/post-project" class="inline-flex h-11 items-center rounded-full bg-brand px-4 text-sm font-semibold text-white hover:bg-violet-400">
          Post a Project
        </RouterLink>
      </div>

      <button
        type="button"
        class="ml-auto grid size-11 place-items-center rounded-full border border-line xl:hidden"
        :aria-expanded="menuOpen"
        aria-controls="mobile-nav"
        @click="menuOpen = !menuOpen"
      >
        <Menu v-if="!menuOpen" class="size-5" />
        <X v-else class="size-5" />
        <span class="sr-only">{{ menuOpen ? 'Close menu' : 'Open menu' }}</span>
      </button>
    </div>

    <div v-if="menuOpen" id="mobile-nav" class="max-h-[calc(100vh-4rem)] overflow-auto border-t border-line bg-ink xl:hidden">
      <nav class="flex flex-col px-4 py-3" aria-label="Mobile">
        <RouterLink
          v-for="item in primaryNav"
          :key="item.to"
          :to="item.to"
          class="rounded-xl px-3 py-3 text-base font-medium"
          :class="current(item.to, item.exact) ? 'bg-card text-foam' : 'text-muted'"
          @click="closeMenus"
        >
          {{ item.label }}
        </RouterLink>
        <div class="mt-3 grid gap-2 border-t border-line pt-4 pb-4">
          <RouterLink v-if="!auth.user" to="/login" class="rounded-full border border-line px-4 py-3 text-center text-sm font-semibold" @click="closeMenus">Login</RouterLink>
          <RouterLink v-if="!auth.user" to="/register?type=freelancer&capability=provide" class="rounded-full border border-line px-4 py-3 text-center text-sm font-semibold" @click="closeMenus">Join as Talent</RouterLink>
          <RouterLink to="/post-project" class="rounded-full bg-brand px-4 py-3 text-center text-sm font-semibold text-white" @click="closeMenus">Post a Project</RouterLink>
          <button v-if="auth.user" type="button" class="rounded-full border border-line px-4 py-3 text-sm font-semibold" @click="logout">Log out</button>
        </div>
      </nav>
    </div>
  </header>
</template>
