<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { Pause, Play } from '@lucide/vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'

defineProps<{
  poster: string
  title: string
}>()

const playing = ref(false)
const progress = ref(0)
let timer = 0

const timecode = computed(() => {
  const total = Math.round((progress.value / 100) * 92)
  const minutes = Math.floor(total / 60)
  const seconds = total % 60
  return `00:0${minutes}:${seconds.toString().padStart(2, '0')}`
})

function toggle() {
  playing.value = !playing.value
  window.clearInterval(timer)
  if (!playing.value) return
  timer = window.setInterval(() => {
    progress.value = progress.value >= 100 ? 0 : progress.value + 0.35
  }, 100)
}

onUnmounted(() => window.clearInterval(timer))
</script>

<template>
  <div class="overflow-hidden rounded-2xl border border-line bg-card">
    <div class="relative">
      <MediaFrame :src="poster" :alt="`${title} showreel`" class="aspect-video" />
      <div class="absolute inset-0 bg-ink/30" :class="playing ? 'bg-ink/55' : ''" />
      <button
        type="button"
        class="absolute inset-0 grid place-items-center"
        :aria-label="playing ? 'Pause showreel preview' : 'Play showreel preview'"
        @click="toggle"
      >
        <span class="grid size-16 place-items-center rounded-full bg-brand text-white">
          <Pause v-if="playing" class="size-6" />
          <Play v-else class="size-6 translate-x-0.5" />
        </span>
      </button>
    </div>
    <div class="space-y-3 p-4">
      <div class="flex items-center justify-between text-xs text-muted">
        <span>{{ timecode }}</span>
        <span>01:32</span>
      </div>
      <div class="h-1 overflow-hidden rounded-full bg-ink">
        <div class="h-full bg-brand" :style="{ width: `${progress}%` }" />
      </div>
      <p class="text-sm leading-6 text-muted">
        Showreel preview for {{ title }}. Protected playback through Bunny Stream connects at this player in production.
      </p>
    </div>
  </div>
</template>
