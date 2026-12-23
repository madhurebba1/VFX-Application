<script setup lang="ts">
import { computed } from 'vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { dashboardTitle } from '@/data/dashboardNav'
import { fetchDashboard } from '@/services/dashboard'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { data, loading, error, load } = useAsyncData(fetchDashboard)
const title = computed(() => dashboardTitle(auth.user?.accountType))

const cards = computed(() => {
  const stats = data.value
  if (!stats) return []
  return [
    { label: 'Profile', value: stats.profile_complete ? 'Complete' : 'Needs details' },
    { label: 'Active proposals', value: String(stats.proposals.active) },
    { label: 'Accepted proposals', value: String(stats.proposals.accepted) },
    { label: 'Active assignments', value: String(stats.assignments.active) },
    { label: 'Pending deliverables', value: String(stats.deliverables.pending) },
    { label: 'Unread messages', value: String(stats.messages.unread) },
    { label: 'Unread notifications', value: String(stats.notifications.unread) },
    { label: 'Open projects', value: String(stats.projects.open) },
  ]
})
</script>

<template>
  <section>
    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-ice">{{ title }} dashboard</p>
    <h1 class="mt-2 text-3xl font-semibold tracking-tight">Overview</h1>
    <p class="mt-2 max-w-2xl text-sm leading-6 text-muted">Live counts from your RebbaStudio account. These figures come from the API, not sample records.</p>
    <div v-if="loading" class="mt-8"><SkeletonCard /></div>
    <EmptyState v-else-if="error" title="Overview unavailable" :text="error">
      <button type="button" class="text-sm font-semibold text-foam" @click="load">Try again</button>
    </EmptyState>
    <div v-else class="mt-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <article v-for="card in cards" :key="card.label" class="rounded-2xl border border-line bg-card p-5">
        <p class="text-xs uppercase tracking-[0.14em] text-muted">{{ card.label }}</p>
        <p class="mt-3 text-2xl font-semibold">{{ card.value }}</p>
      </article>
    </div>
    <section v-if="data?.recent_activity?.length" class="mt-8">
      <h2 class="text-xl font-semibold">Recent activity</h2>
      <ul class="mt-4 grid gap-3">
        <li v-for="item in data.recent_activity" :key="item.id" class="rounded-2xl border border-line bg-panel p-4">
          <p class="text-sm">{{ String(item.data.message ?? item.type) }}</p>
          <p class="mt-1 text-xs text-muted">{{ item.created_at }}</p>
        </li>
      </ul>
    </section>
  </section>
</template>
