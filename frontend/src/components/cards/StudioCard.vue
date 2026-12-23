<script setup lang="ts">
import { RouterLink } from 'vue-router'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import type { Studio, ViewMode } from '@/types'
import { studioSizeLabel } from '@/utils/format'

withDefaults(defineProps<{
  studio: Studio
  layout?: ViewMode
  profileBase?: string
  actionLabel?: string
}>(), {
  layout: 'grid',
  profileBase: '/studios',
  actionLabel: 'View Studio',
})
</script>

<template>
  <RouterLink
    :to="`${profileBase}/${studio.slug}`"
    class="group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-card transition hover:border-zinc-500"
  >
    <div :class="layout === 'list' ? 'grid md:grid-cols-[280px_1fr]' : ''">
      <MediaFrame :src="studio.cover" :alt="`${studio.name} cover`" class="aspect-[16/8]" />
      <div class="flex min-w-0 flex-1 flex-col p-5">
        <div class="-mt-10 mb-3 flex items-end gap-3" :class="layout === 'list' ? 'md:mt-0' : ''">
          <span class="grid size-12 place-items-center rounded-xl border border-line bg-ink text-sm font-semibold">{{ studio.mark }}</span>
        </div>
        <h3 class="text-lg font-semibold tracking-tight">{{ studio.name }}</h3>
        <p class="mt-1 text-sm text-muted">{{ studio.location }}</p>
        <ul class="mt-4 flex flex-wrap gap-1.5">
          <li v-for="item in studio.specializations" :key="item" class="rounded-full bg-ink px-2.5 py-1 text-xs text-muted">{{ item }}</li>
        </ul>
        <p class="mt-4 text-sm text-foam">{{ studioSizeLabel[studio.sizeCategory] }} · {{ studio.teamSize }} people</p>
        <div class="mt-4 grid grid-cols-3 gap-2">
          <MediaFrame
            v-for="item in studio.portfolio.slice(0, 3)"
            :key="item.id"
            :src="item.image"
            :alt="item.title"
            class="aspect-video rounded-lg"
          />
        </div>
        <span class="mt-5 inline-flex h-10 items-center justify-center self-start rounded-full bg-brand px-4 text-sm font-semibold text-white">
          {{ actionLabel }}
        </span>
      </div>
    </div>
  </RouterLink>
</template>
