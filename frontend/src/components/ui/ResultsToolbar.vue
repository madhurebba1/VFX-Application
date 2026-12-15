<script setup lang="ts">
import { LayoutGrid, List, Search } from '@lucide/vue'
import type { ViewMode } from '@/types'

defineProps<{
  countLabel: string
  placeholder: string
  sorts: Array<{ value: string; label: string }>
}>()

const query = defineModel<string>('query', { required: true })
const sort = defineModel<string>('sort', { required: true })
const view = defineModel<ViewMode>('view', { required: true })
</script>

<template>
  <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
    <label class="relative block min-w-0 flex-1">
      <span class="sr-only">Search</span>
      <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
      <input
        v-model="query"
        type="search"
        :placeholder="placeholder"
        class="h-11 w-full rounded-full border border-line bg-ink pr-4 pl-10 text-base text-foam outline-none placeholder:text-zinc-500 focus:border-brand"
      />
    </label>
    <div class="flex items-center gap-2">
      <label class="sr-only" for="sort-results">Sort</label>
      <select
        id="sort-results"
        v-model="sort"
        class="h-11 rounded-full border border-line bg-ink px-4 text-sm text-foam outline-none focus:border-brand"
      >
        <option v-for="option in sorts" :key="option.value" :value="option.value">{{ option.label }}</option>
      </select>
      <div class="flex rounded-full border border-line p-1">
        <button
          type="button"
          class="grid size-9 place-items-center rounded-full"
          :class="view === 'grid' ? 'bg-card text-foam' : 'text-muted'"
          aria-label="Grid view"
          :aria-pressed="view === 'grid'"
          @click="view = 'grid'"
        >
          <LayoutGrid class="size-4" />
        </button>
        <button
          type="button"
          class="grid size-9 place-items-center rounded-full"
          :class="view === 'list' ? 'bg-card text-foam' : 'text-muted'"
          aria-label="List view"
          :aria-pressed="view === 'list'"
          @click="view = 'list'"
        >
          <List class="size-4" />
        </button>
      </div>
    </div>
    <p class="text-sm text-muted lg:ml-1">{{ countLabel }}</p>
  </div>
</template>
