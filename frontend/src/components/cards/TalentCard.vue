<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AppBadge from '@/components/ui/AppBadge.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import type { Talent, ViewMode } from '@/types'
import { availabilityLabel } from '@/utils/format'

withDefaults(defineProps<{
  talent: Talent
  layout?: ViewMode
}>(), {
  layout: 'grid',
})

function tone(availability: Talent['availability']) {
  if (availability === 'available') return 'ice' as const
  if (availability === 'limited') return 'warn' as const
  return 'default' as const
}
</script>

<template>
  <RouterLink
    :to="`/talent/${talent.slug}`"
    class="group flex h-full overflow-hidden rounded-2xl border border-line bg-card transition hover:border-zinc-500"
    :class="layout === 'list' ? 'flex-col md:flex-row' : 'flex-col'"
  >
    <MediaFrame
      :src="talent.avatar"
      :alt="`${talent.name} profile`"
      :class="layout === 'list' ? 'aspect-[4/3] md:aspect-auto md:w-60 md:shrink-0' : 'aspect-[4/3]'"
    />
    <div class="flex min-w-0 flex-1 flex-col p-5">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h3 class="text-lg font-semibold tracking-tight">{{ talent.name }}</h3>
          <p class="mt-1 text-sm text-ice">{{ talent.title }}</p>
        </div>
        <AppBadge :tone="tone(talent.availability)">{{ availabilityLabel[talent.availability] }}</AppBadge>
      </div>
      <p class="mt-3 line-clamp-2 text-sm leading-6 text-muted">{{ talent.shortDescription }}</p>
      <ul class="mt-4 flex flex-wrap gap-1.5">
        <li v-for="skill in talent.skills.slice(0, 3)" :key="skill" class="rounded-full bg-ink px-2.5 py-1 text-xs text-muted">{{ skill }}</li>
      </ul>
      <p class="mt-4 text-sm text-foam">{{ talent.software.join(' · ') }}</p>
      <p class="mt-1 text-sm text-muted">{{ talent.experienceYears }} years · {{ talent.location }}</p>
      <div class="mt-4 grid grid-cols-3 gap-2">
        <MediaFrame
          v-for="item in talent.portfolio.slice(0, 3)"
          :key="item.id"
          :src="item.image"
          :alt="item.title"
          class="aspect-video rounded-lg"
        />
      </div>
      <span class="mt-5 inline-flex h-10 items-center justify-center self-start rounded-full bg-brand px-4 text-sm font-semibold text-white">
        View Profile
      </span>
    </div>
  </RouterLink>
</template>
