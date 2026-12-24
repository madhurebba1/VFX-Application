<script setup lang="ts">
import { computed, ref } from 'vue'
import { SlidersHorizontal } from '@lucide/vue'
import StudioCard from '@/components/cards/StudioCard.vue'
import ChoiceList from '@/components/ui/ChoiceList.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import FilterPanel from '@/components/ui/FilterPanel.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import ResultsToolbar from '@/components/ui/ResultsToolbar.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { categories } from '@/data/categories'
import { useAsyncData } from '@/composables/useAsyncData'
import { isDemoCatalog } from '@/data/demoCatalog'
import { fetchStudios } from '@/services/catalog'
import type { ViewMode } from '@/types'
import { matchesQuery, relevanceRank } from '@/utils/search'

const { data, loading, error, load } = useAsyncData(fetchStudios)
const filtersOpen = ref(false)
const query = ref('')
const specialization = ref('all')
const location = ref('all')
const size = ref('all')
const sort = ref('relevance')
const view = ref<ViewMode>('grid')

const locations = computed(() => {
  const names = new Set((data.value ?? []).map((studio) => studio.location))
  return [{ value: 'all', label: 'All locations' }, ...[...names].sort().map((name) => ({ value: name, label: name }))]
})

const filtered = computed(() => {
  const list = (data.value ?? []).filter((studio) => {
    const queryMatch = matchesQuery(query.value, [studio.name, studio.location, studio.specializations, studio.description])
    const specMatch = specialization.value === 'all' || studio.specializations.includes(specialization.value)
    const locationMatch = location.value === 'all' || studio.location === location.value
    const sizeMatch = size.value === 'all' || studio.sizeCategory === size.value
    return queryMatch && specMatch && locationMatch && sizeMatch
  })
  return [...list].sort((a, b) => {
    if (sort.value === 'size') return b.teamSize - a.teamSize
    if (sort.value === 'name') return a.name.localeCompare(b.name)
    const rank = relevanceRank(query.value, a.name, a.specializations.join(' ')) - relevanceRank(query.value, b.name, b.specializations.join(' '))
    return rank || b.teamSize - a.teamSize
  })
})

const showingDemo = computed(() => isDemoCatalog(filtered.value))

function reset() {
  query.value = ''
  specialization.value = 'all'
  location.value = 'all'
  size.value = 'all'
  sort.value = 'relevance'
}
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Facilities"
      title="Explore Studios"
      text="Review VFX studios by the work they finish, where they sit, and the size of the floor."
    />
    <Container class="py-10 md:py-14">
      <p v-if="showingDemo" class="mb-6 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative demo content — sample profiles and work, not verified members or live opportunities.</p>
      <div v-if="error" class="rounded-2xl border border-line bg-card p-8">
        <p class="text-sm text-red-300">{{ error }}</p>
        <button type="button" class="mt-4 text-sm font-semibold" @click="load">Try again</button>
      </div>
      <div v-else class="grid gap-8 lg:grid-cols-[280px_minmax(0,1fr)]">
        <div>
          <button type="button" class="mb-4 inline-flex h-11 items-center gap-2 rounded-full border border-line px-4 text-sm font-semibold lg:hidden" @click="filtersOpen = !filtersOpen">
            <SlidersHorizontal class="size-4" />
            {{ filtersOpen ? 'Hide filters' : 'Show filters' }}
          </button>
          <div :class="filtersOpen ? 'block' : 'hidden lg:block'">
            <FilterPanel @reset="reset">
              <ChoiceList v-model="specialization" label="Specialization" :options="[{ value: 'all', label: 'All specializations' }, ...categories.map((item) => ({ value: item.name, label: item.name }))]" />
              <ChoiceList v-model="location" label="Location" :options="locations" />
              <ChoiceList v-model="size" label="Studio size" :options="[
                { value: 'all', label: 'Any size' },
                { value: 'boutique', label: 'Boutique · 2–10' },
                { value: 'mid', label: 'Mid-size · 11–40' },
                { value: 'large', label: 'Large · 41+' },
              ]" />
            </FilterPanel>
          </div>
        </div>
        <div class="min-w-0">
          <ResultsToolbar
            v-model:query="query"
            v-model:sort="sort"
            v-model:view="view"
            placeholder="Search studios"
            :count-label="loading ? 'Loading studios' : `${filtered.length} studios`"
            :sorts="[
              { value: 'relevance', label: 'Sort: Relevance' },
              { value: 'size', label: 'Sort: Team size' },
              { value: 'name', label: 'Sort: Name' },
            ]"
          />
          <div v-if="loading" class="mt-6 grid gap-5 lg:grid-cols-2">
            <SkeletonCard v-for="index in 4" :key="index" />
          </div>
          <EmptyState v-else-if="filtered.length === 0" class="mt-6" title="No studios match" text="Reset the filters to see the full facility roster.">
            <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="reset">Clear filters</button>
          </EmptyState>
          <div v-else class="mt-6" :class="view === 'grid' ? 'grid gap-5 lg:grid-cols-2' : 'flex flex-col gap-5'">
            <StudioCard v-for="studio in filtered" :key="studio.id" :studio="studio" :layout="view" />
          </div>
        </div>
      </div>
    </Container>
  </div>
</template>
