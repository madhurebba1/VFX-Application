<script setup lang="ts">
import { ref } from 'vue'

defineProps<{
  src: string
  alt: string
  eager?: boolean
}>()

const failed = ref(false)
</script>

<template>
  <div class="relative overflow-hidden bg-panel">
    <img
      v-if="!failed"
      :src="src"
      :alt="alt"
      :loading="eager ? 'eager' : 'lazy'"
      decoding="async"
      class="h-full w-full object-cover"
      @error="failed = true"
    />
    <div v-else class="absolute inset-0 flex items-end bg-panel p-4">
      <span class="text-xs font-medium uppercase tracking-[0.14em] text-muted">{{ alt }}</span>
    </div>
  </div>
</template>
