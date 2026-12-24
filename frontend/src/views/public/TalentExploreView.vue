<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { SlidersHorizontal } from '@lucide/vue'
import TalentCard from '@/components/cards/TalentCard.vue'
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
import { fetchTalent } from '@/services/catalog'
import type { ViewMode } from '@/types'
import { inExperience, matchesQuery, relevanceRank } from '@/utils/search'

const route = useRoute()
const router = useRouter()
const { data, loading, error, load } = useAsyncData(fetchTalent)
const filtersOpen = ref(false)
const query = ref(typeof route.query.q === 'string' ? route.query.q : '')
const category = ref(typeof route.query.category === 'string' ? route.query.category : 'all')
const software = ref('all')
const experience = ref('all')
const availability = ref('all')
const sort = ref('relevance')
const view = ref<ViewMode>('grid')

watch(() => route.query.category, (value) => {
  category.value = typeof value === 'string' ? value : 'all'
})

const softwareOptions = computed(() => {
  const names = new Set((data.value ?? []).flatMap((person) => person.software))
  return [{ value: 'all', label: 'All software' }, ...[...names].sort().map((name) => ({ value: name, label: name }))]
})

const filtered = computed(() => {
  const list = (data.value ?? []).filter((person) => {
    const queryMatch = matchesQuery(query.value, [person.name, person.title, person.skills, person.software, person.categories, person.shortDescription])
    const categoryMatch = category.value === 'all' || person.categories.includes(category.value)
    const softwareMatch = software.value === 'all' || person.software.includes(software.value)
    const availabilityMatch = availability.value === 'all' || person.availability === availability.value
    return queryMatch && categoryMatch && softwareMatch && availabilityMatch && inExperience(person.experienceYears, experience.value)
  })
  const ranked = [...list]
  ranked.sort((a, b) => {
    if (sort.value === 'experience') return b.experienceYears - a.experienceYears
    if (sort.value === 'rating') return b.rating - a.rating
    if (sort.value === 'name') return a.name.localeCompare(b.name)
    const rank = relevanceRank(query.value, a.name, `${a.title} ${a.skills.join(' ')}`) - relevanceRank(query.value, b.name, `${b.title} ${b.skills.join(' ')}`)
    return rank || b.rating - a.rating
  })
  return ranked
})

const showingDemo = computed(() => isDemoCatalog(filtered.value))

function reset() {
  query.value = ''
  category.value = 'all'
  software.value = 'all'
  experience.value = 'all'
  availability.value = 'all'
  sort.value = 'relevance'
  void router.replace({ path: '/talent' })
}
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Artists and teams"
      title="Explore Talent"
      text="Find compositors, FX artists, riggers, and designers by discipline, software, and the years they have spent on production."
    />
    <Container class="py-10 md:py-14">
      <p v-if="showingDemo" class="mb-6 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative demo content — sample profiles and work, not verified members or live opportunities.</p>
      <div v-if="error" class="rounded-2xl border border-line bg-card p-8">
        <p class="text-sm text-red-300">{{ error }}</p>
        <button type="button" class="mt-4 text-sm font-semibold text-foam" @click="load">Try again</button>
      </div>
      <div v-else class="grid gap-8 lg:grid-cols-[280px_minmax(0,1fr)]">
        <div>
          <button type="button" class="mb-4 inline-flex h-11 items-center gap-2 rounded-full border border-line px-4 text-sm font-semibold lg:hidden" @click="filtersOpen = !filtersOpen">
            <SlidersHorizontal class="size-4" />
            {{ filtersOpen ? 'Hide filters' : 'Show filters' }}
          </button>
          <div :class="filtersOpen ? 'block' : 'hidden lg:block'">
            <FilterPanel @reset="reset">
              <ChoiceList v-model="category" label="VFX category" :options="[{ value: 'all', label: 'All categories' }, ...categories.map((item) => ({ value: item.name, label: item.name }))]" />
              <ChoiceList v-model="software" label="Software" :options="softwareOptions" />
              <ChoiceList v-model="experience" label="Experience" :options="[
                { value: 'all', label: 'Any experience' },
                { value: 'lt4', label: 'Under 4 years' },
                { value: 'y4_7', label: '4–7 years' },
                { value: 'y8_12', label: '8–12 years' },
                { value: 'y13', label: '13+ years' },
              ]" />
              <ChoiceList v-model="availability" label="Availability" :options="[
                { value: 'all', label: 'Any availability' },
                { value: 'available', label: 'Available' },
                { value: 'limited', label: 'Limited' },
                { value: 'booked', label: 'Booked' },
              ]" />
            </FilterPanel>
          </div>
        </div>
        <div class="min-w-0">
          <ResultsToolbar
            v-model:query="query"
            v-model:sort="sort"
            v-model:view="view"
            placeholder="Search by name or skill"
            :count-label="loading ? 'Loading artists' : `${filtered.length} artists`"
            :sorts="[
              { value: 'relevance', label: 'Sort: Relevance' },
              { value: 'experience', label: 'Sort: Experience' },
              { value: 'rating', label: 'Sort: Rating' },
              { value: 'name', label: 'Sort: Name' },
            ]"
          />
          <div v-if="loading" class="mt-6 grid gap-5 md:grid-cols-2">
            <SkeletonCard v-for="index in 4" :key="index" />
          </div>
          <EmptyState v-else-if="filtered.length === 0" class="mt-6" title="No artists match these filters" text="Try another discipline or clear the search. The directory covers the main VFX departments.">
            <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="reset">Clear filters</button>
          </EmptyState>
          <div v-else class="mt-6" :class="view === 'grid' ? 'grid gap-5 md:grid-cols-2' : 'flex flex-col gap-5'">
            <TalentCard v-for="person in filtered" :key="person.id" :talent="person" :layout="view" />
          </div>
        </div>
      </div>
    </Container>
  </div>
</template>
