<script setup lang="ts">
import { onMounted, ref } from 'vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { fetchMyMedia, type MediaItem } from '@/services/media'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const items = ref<MediaItem[]>([])
const error = ref('')

onMounted(async () => {
  try {
    items.value = await fetchMyMedia()
  } catch (cause) {
    error.value = apiError(cause)
  }
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Studio verification</h1>
    <p class="mt-2 max-w-2xl text-sm leading-6 text-muted">
      Email verification is required before marketplace actions. Public studio media stays unpublished until an administrator approves it.
    </p>
    <dl class="mt-6 grid gap-3 rounded-2xl border border-line bg-card p-5">
      <div>
        <dt class="text-xs uppercase tracking-[0.14em] text-muted">Email</dt>
        <dd class="mt-1">{{ auth.user?.emailVerified ? 'Verified' : 'Pending verification' }}</dd>
      </div>
      <div>
        <dt class="text-xs uppercase tracking-[0.14em] text-muted">Account</dt>
        <dd class="mt-1">{{ auth.user?.organization || auth.user?.name }}</dd>
      </div>
    </dl>
    <h2 class="mt-8 text-xl font-semibold">Submitted media</h2>
    <p v-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-4" title="No media submitted" text="Submit a showreel or studio image to start review." />
    <ul v-else class="mt-4 grid gap-3">
      <li v-for="item in items" :key="item.id" class="rounded-2xl border border-line bg-panel p-4">
        <p class="font-semibold">{{ item.title || item.category || 'Media item' }}</p>
        <p class="text-sm text-muted">{{ item.review_status || 'submitted' }}</p>
      </li>
    </ul>
  </section>
</template>
