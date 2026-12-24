<script setup lang="ts">
import { computed, ref } from 'vue'
import StudioCard from '@/components/cards/StudioCard.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { isDemoCatalog } from '@/data/demoCatalog'
import { fetchTeams } from '@/services/catalog'
import { matchesQuery } from '@/utils/search'

const { data, loading, error, load } = useAsyncData(fetchTeams)
const query = ref('')
const filtered = computed(() => (data.value ?? []).filter((team) => matchesQuery(query.value, [team.name, team.location, team.description])))
const showingDemo = computed(() => isDemoCatalog(filtered.value))
</script>

<template>
  <div>
    <PageHeader eyebrow="Independent teams" title="Explore VFX Teams" text="Published independent teams from the marketplace API." />
    <Container class="py-10">
      <p v-if="showingDemo" class="mb-6 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative demo content — sample profiles and work, not verified members or live opportunities.</p>
      <input v-model="query" class="mb-6 h-11 w-full max-w-md rounded-xl border border-line bg-card px-3" placeholder="Search teams">
      <div v-if="loading" class="grid gap-4 md:grid-cols-2"><SkeletonCard /><SkeletonCard /></div>
      <EmptyState v-else-if="error" title="Teams unavailable" :text="error">
        <button type="button" class="text-sm font-semibold" @click="load">Try again</button>
      </EmptyState>
      <EmptyState v-else-if="filtered.length === 0" title="No published teams" text="Independent team profiles appear here after they are created on RebbaStudio." />
      <div v-else class="grid gap-4 md:grid-cols-2">
        <StudioCard v-for="team in filtered" :key="team.slug" :studio="team" profile-base="/teams" action-label="View Team" />
      </div>
    </Container>
  </div>
</template>
