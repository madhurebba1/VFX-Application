<script setup lang="ts">
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
</script>

<template>
  <div class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[min(100%-2rem,22rem)] flex-col gap-2">
    <div
      v-for="toast in ui.toasts"
      :key="toast.id"
      class="pointer-events-auto rounded-xl border px-4 py-3 text-sm shadow-lg"
      :class="toast.tone === 'error' ? 'border-red-900/80 bg-[#2a1215] text-red-100' : 'border-line bg-card text-foam'"
      role="status"
    >
      {{ toast.message }}
    </div>
  </div>
</template>
