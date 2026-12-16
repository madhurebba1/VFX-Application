<script setup lang="ts">
import MediaFrame from '@/components/ui/MediaFrame.vue'

defineProps<{
  poster: string
  title: string
}>()
</script>

<template>
  <figure class="overflow-hidden rounded-2xl border border-line bg-card">
    <div class="relative">
      <MediaFrame :src="poster" :alt="`${title} showreel still`" class="aspect-video" />
      <p class="absolute top-4 left-4 rounded-full border border-line bg-ink/80 px-3 py-1 text-xs font-semibold tracking-wide text-foam">
        Still preview
      </p>
    </div>
    <figcaption class="space-y-1 p-4">
      <p class="text-sm font-medium text-foam">{{ title }}</p>
      <p class="text-sm leading-6 text-muted">
        This frontend preview shows a still from the reel. Video playback is not part of this demo.
      </p>
    </figcaption>
  </figure>
</template>
