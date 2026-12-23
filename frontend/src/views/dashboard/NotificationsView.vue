<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { fetchNotifications, markAllNotificationsRead, markNotificationRead, type NotificationRecord } from '@/services/dashboard'
import { useUiStore } from '@/stores/ui'

const router = useRouter()
const ui = useUiStore()
const items = ref<NotificationRecord[]>([])
const unread = ref(0)
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const result = await fetchNotifications()
    items.value = result.items
    unread.value = result.unread
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

function target(item: NotificationRecord): string | null {
  const data = item.data
  if (typeof data.conversation_id === 'number' || typeof data.conversation_id === 'string') return '/dashboard/messages'
  if (typeof data.assignment_id === 'number' || typeof data.assignment_id === 'string') return '/dashboard/assignments'
  if (typeof data.proposal_id === 'number' || typeof data.proposal_id === 'string') return '/dashboard/proposals'
  if (typeof data.project_slug === 'string') return `/projects/${data.project_slug}`
  if (typeof data.invitation_token === 'string') return '/dashboard/invitations'
  return null
}

async function read(item: NotificationRecord) {
  await markNotificationRead(item.id)
  const to = target(item)
  if (to) void router.push(to)
  else await load()
}

async function readAll() {
  try {
    await markAllNotificationsRead()
    ui.notify('Notifications marked read.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-3xl font-semibold tracking-tight">Notifications</h1>
        <p class="mt-2 text-sm text-muted">{{ unread }} unread</p>
      </div>
      <AppButton variant="secondary" @click="readAll">Mark all read</AppButton>
    </div>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading notifications…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No notifications" text="Proposal, assignment, invitation, and message events appear here." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="rounded-2xl border border-line bg-card p-4">
        <p class="font-semibold">{{ String(item.data.message ?? item.type) }}</p>
        <p class="text-sm text-muted">{{ item.created_at }} · {{ item.read_at ? 'Read' : 'Unread' }}</p>
        <div class="mt-3 flex gap-2">
          <AppButton v-if="!item.read_at" size="sm" variant="secondary" @click="read(item)">Mark read</AppButton>
          <AppButton v-if="target(item)" size="sm" variant="ghost" @click="read(item)">Open</AppButton>
        </div>
      </li>
    </ul>
  </section>
</template>
