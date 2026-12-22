<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AppBadge from '@/components/ui/AppBadge.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import type { Project, ViewMode } from '@/types'
import { formatBudget, formatDate, projectTypeLabel } from '@/utils/format'

withDefaults(defineProps<{
  project: Project
  layout?: ViewMode
}>(), {
  layout: 'grid',
})
</script>

<template>
  <RouterLink
    :to="`/projects/${project.slug}`"
    class="group flex h-full overflow-hidden rounded-2xl border border-line bg-card transition hover:border-zinc-500"
    :class="layout === 'list' ? 'flex-col md:flex-row' : 'flex-col'"
  >
    <MediaFrame
      :src="project.thumbnail"
      :alt="`${project.title} thumbnail`"
      :class="layout === 'list' ? 'aspect-video md:aspect-auto md:w-72 md:shrink-0' : 'aspect-video'"
    />
    <div class="flex min-w-0 flex-1 flex-col p-5">
      <div class="flex flex-wrap items-center gap-2">
        <AppBadge tone="brand">{{ project.category }}</AppBadge>
        <span class="text-xs text-muted">{{ projectTypeLabel[project.projectType] }}</span>
      </div>
      <h3 class="mt-3 text-lg font-semibold tracking-tight">{{ project.title }}</h3>
      <p class="mt-1 text-sm text-muted">{{ project.organization }}</p>
      <p class="mt-3 line-clamp-2 text-sm leading-6 text-muted">{{ project.summary }}</p>
      <ul class="mt-4 flex flex-wrap gap-1.5">
        <li v-for="skill in project.skills.slice(0, 3)" :key="skill" class="rounded-full bg-ink px-2.5 py-1 text-xs text-muted">{{ skill }}</li>
      </ul>
      <div class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        <span>{{ formatBudget(project.budgetMin, project.budgetMax, project.currency) }}</span>
        <span class="text-muted">Due {{ formatDate(project.deadline) }}</span>
      </div>
      <p v-if="layout === 'list'" class="mt-3 text-sm text-muted">
        {{ project.software.join(' · ') }}
      </p>
      <span class="mt-5 inline-flex h-10 items-center justify-center self-start rounded-full bg-brand px-4 text-sm font-semibold text-white">
        View Project
      </span>
    </div>
  </RouterLink>
</template>
