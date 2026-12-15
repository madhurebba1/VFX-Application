<script setup lang="ts">
import { RouterLink } from 'vue-router'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import type { Category } from '@/types'

defineProps<{
  category: Category
}>()
</script>

<template>
  <RouterLink
    :to="{ path: '/projects', query: { category: category.name } }"
    class="group relative block aspect-[4/5] overflow-hidden rounded-2xl border border-line"
  >
    <MediaFrame
      :src="category.image"
      :alt="category.name"
      class="absolute inset-0 h-full transition duration-500 group-hover:scale-[1.03]"
    />
    <div class="absolute inset-0 bg-gradient-to-t from-ink via-ink/55 to-ink/10" />
    <div class="absolute inset-x-0 bottom-0 p-5">
      <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ice">Discipline</p>
      <h3 class="mt-2 text-xl font-semibold tracking-tight">{{ category.name }}</h3>
      <p class="mt-2 line-clamp-2 text-sm leading-6 text-muted">{{ category.description }}</p>
    </div>
  </RouterLink>
</template>
