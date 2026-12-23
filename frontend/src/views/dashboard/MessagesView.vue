<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import {
  downloadMessageAttachment,
  fetchConversations,
  fetchMessages,
  markConversationRead,
  sendMessage,
  type ConversationRecord,
  type MessageRecord,
} from '@/services/dashboard'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
const conversations = ref<ConversationRecord[]>([])
const messages = ref<MessageRecord[]>([])
const active = ref<number | null>(null)
const body = ref('')
const file = ref<File | null>(null)
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    conversations.value = await fetchConversations()
    if (!active.value && conversations.value[0]) await open(conversations.value[0].id)
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function open(id: number) {
  active.value = id
  messages.value = await fetchMessages(id)
  await markConversationRead(id)
}

async function submit() {
  if (!active.value || !body.value.trim()) return
  try {
    await sendMessage(active.value, body.value.trim(), file.value)
    body.value = ''
    file.value = null
    messages.value = await fetchMessages(active.value)
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

function onFile(event: Event) {
  file.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Messages</h1>
    <p class="mt-2 text-sm text-muted">Private conversations stay limited to participants. Attachments use the existing private storage path.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading conversations…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="conversations.length === 0" class="mt-6" title="No conversations" text="Open a conversation from an assignment to start messaging." />
    <div v-else class="mt-6 grid gap-4 lg:grid-cols-[240px_1fr]">
      <ul class="grid gap-2">
        <li v-for="item in conversations" :key="item.id">
          <button type="button" class="w-full rounded-xl border border-line px-3 py-2 text-left text-sm" :class="active === item.id ? 'bg-card' : 'bg-panel'" @click="open(item.id)">
            {{ item.subject || `Conversation ${item.id}` }}
            <span v-if="item.unread_count" class="ml-2 text-ice">{{ item.unread_count }}</span>
          </button>
        </li>
      </ul>
      <div class="rounded-2xl border border-line bg-card p-4">
        <ul class="grid max-h-96 gap-3 overflow-auto">
          <li v-for="item in messages" :key="item.id">
            <p class="text-xs text-muted">{{ item.sender?.name }}</p>
            <p class="text-sm">{{ item.body }}</p>
            <button
              v-if="item.attachment"
              type="button"
              class="mt-1 text-sm text-ice"
              @click="downloadMessageAttachment(item.id, item.attachment.name || 'attachment')"
            >
              {{ item.attachment.name || 'Download attachment' }}
            </button>
          </li>
        </ul>
        <form class="mt-4 grid gap-2" @submit.prevent="submit">
          <input v-model="body" class="h-11 rounded-xl border border-line bg-panel px-3" placeholder="Write a message">
          <input type="file" @change="onFile">
          <AppButton type="submit">Send</AppButton>
        </form>
      </div>
    </div>
  </section>
</template>
