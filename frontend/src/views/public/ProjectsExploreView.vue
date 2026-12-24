<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { SlidersHorizontal } from '@lucide/vue'
import ProjectCard from '@/components/cards/ProjectCard.vue'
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
import { fetchProjects } from '@/services/catalog'
import type { ProjectType, ViewMode } from '@/types'
import { projectTypeLabel } from '@/utils/format'
import { budgetBand, deadlineBand, matchesQuery, relevanceRank } from '@/utils/search'

const route = useRoute()
const router = useRouter()
const { data, loading, error, load } = useAsyncData(fetchProjects)
const filtersOpen = ref(false)
const query = ref('')
const category = ref(typeof route.query.category === 'string' ? route.query.category : 'all')
const software = ref('all')
const budget = ref('all')
const projectType = ref('all')
const deadline = ref('all')
const sort = ref('newest')
const view = ref<ViewMode>('grid')

watch(() => route.query.category, (value) => {
  category.value = typeof value === 'string' ? value : 'all'
})

const softwareOptions = computed(() => {
  const names = new Set((data.value ?? []).flatMap((project) => project.software))
  return [{ value: 'all', label: 'All software' }, ...[...names].sort().map((name) => ({ value: name, label: name }))]
})

const typeOptions = (['feature', 'commercial', 'episodic', 'game', 'short'] as ProjectType[]).map((value) => ({
  value,
  label: projectTypeLabel[value],
}))

const filtered = computed(() => {
  const list = (data.value ?? []).filter((project) => {
    const queryMatch = matchesQuery(query.value, [project.title, project.organization, project.summary, project.skills, project.software, project.category])
    const categoryMatch = category.value === 'all' || project.category === category.value
    const softwareMatch = software.value === 'all' || project.software.includes(software.value)
    const budgetMatch = budget.value === 'all' || budgetBand(project.budgetMin, project.budgetMax) === budget.value
    const typeMatch = projectType.value === 'all' || project.projectType === projectType.value
    const deadlineMatch = deadline.value === 'all' || deadlineBand(project.deadline) === deadline.value
    return queryMatch && categoryMatch && softwareMatch && budgetMatch && typeMatch && deadlineMatch
  })
  return [...list].sort((a, b) => {
    if (sort.value === 'budget') return b.budgetMax - a.budgetMax
    if (sort.value === 'deadline') return new Date(a.deadline).getTime() - new Date(b.deadline).getTime()
    if (sort.value === 'relevance') {
      return relevanceRank(query.value, a.title, a.summary) - relevanceRank(query.value, b.title, b.summary)
    }
    return new Date(b.postedAt).getTime() - new Date(a.postedAt).getTime()
  })
})

const showingDemo = computed(() => isDemoCatalog(filtered.value))

function reset() {
  query.value = ''
  category.value = 'all'
  software.value = 'all'
  budget.value = 'all'
  projectType.value = 'all'
  deadline.value = 'all'
  sort.value = 'newest'
  void router.replace({ path: '/projects' })
}
</script>

<template>
  <div>
    <PageHeader
      eyebrow="The board"
      title="Explore Projects"
      text="VFX packages from features, series, commercials, and game cinematics. Filter by department, software, budget, and deadline."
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
              <ChoiceList v-model="category" label="Category" :options="[{ value: 'all', label: 'All categories' }, ...categories.map((item) => ({ value: item.name, label: item.name }))]" />
              <ChoiceList v-model="software" label="Required software" :options="softwareOptions" />
              <ChoiceList v-model="budget" label="Budget" :options="[
                { value: 'all', label: 'Any budget' },
                { value: 'under15', label: 'Under ₹15,000' },
                { value: 'mid', label: '₹15,000 – ₹40,000' },
                { value: 'high', label: '₹40,000 – ₹100,000' },
                { value: 'major', label: '₹100,000 and above' },
              ]" />
              <ChoiceList v-model="projectType" label="Project type" :options="[{ value: 'all', label: 'All types' }, ...typeOptions]" />
              <ChoiceList v-model="deadline" label="Deadline" :options="[
                { value: 'all', label: 'Any deadline' },
                { value: '30', label: 'Within 30 days' },
                { value: '90', label: 'Within 90 days' },
                { value: 'later', label: 'Later than 90 days' },
              ]" />
            </FilterPanel>
          </div>
        </div>
        <div class="min-w-0">
          <ResultsToolbar
            v-model:query="query"
            v-model:sort="sort"
            v-model:view="view"
            placeholder="Search projects"
            :count-label="loading ? 'Loading projects' : `${filtered.length} projects`"
            :sorts="[
              { value: 'newest', label: 'Sort: Newest' },
              { value: 'relevance', label: 'Sort: Relevance' },
              { value: 'deadline', label: 'Sort: Deadline' },
              { value: 'budget', label: 'Sort: Budget' },
            ]"
          />
          <div v-if="loading" class="mt-6 grid gap-5 md:grid-cols-2">
            <SkeletonCard v-for="index in 4" :key="index" />
          </div>
          <EmptyState v-else-if="filtered.length === 0" class="mt-6" title="No projects match" text="Adjust the budget, software, or category. You can also post a package from the header.">
            <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="reset">Clear filters</button>
          </EmptyState>
          <div v-else class="mt-6" :class="view === 'grid' ? 'grid gap-5 xl:grid-cols-2' : 'flex flex-col gap-5'">
            <ProjectCard v-for="project in filtered" :key="project.id" :project="project" :layout="view" />
          </div>
        </div>
      </div>
    </Container>
  </div>
</template>
