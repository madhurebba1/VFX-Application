<script setup lang="ts">
import MediaFrame from '@/components/ui/MediaFrame.vue'

defineProps<{
  poster: string
  title: string
  youtubeId?: string | null
}>()
</script>

<template>
  <figure class="overflow-hidden rounded-2xl border border-line bg-card">
    <div v-if="youtubeId" class="aspect-video">
      <iframe
        class="h-full w-full"
        :src="`https://www.youtube.com/embed/${youtubeId}`"
        :title="`${title} showreel`"
        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
        allowfullscreen
      />
    </div>
    <div v-else class="relative">
      <MediaFrame :src="poster" :alt="`${title} showreel still`" class="aspect-video" />
      <p class="absolute top-4 left-4 rounded-full border border-line bg-ink/80 px-3 py-1 text-xs font-semibold tracking-wide text-foam">
        Still preview
      </p>
    </div>
    <figcaption class="space-y-1 p-4">
      <p class="text-sm font-medium text-foam">{{ title }}</p>
      <p v-if="!youtubeId" class="text-sm leading-6 text-muted">
        A published showreel appears here after review.
      </p>
    </figcaption>
  </figure>
</template>
