<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchTeamProfile } from '@/services/catalog'

const route = useRoute()
const slug = computed(() => String(route.params.slug ?? ''))
const { data: team, loading, error, load } = useAsyncData(() => fetchTeamProfile(slug.value), slug)
</script>

<template>
  <div>
    <div v-if="loading" class="mx-auto max-w-7xl px-4 py-10"><SkeletonCard /></div>
    <EmptyState v-else-if="error || !team" class="mx-auto mt-10 max-w-3xl" title="Team unavailable" :text="error || 'This team profile is not published.'">
      <AppButton to="/teams" variant="secondary">Back to teams</AppButton>
    </EmptyState>
    <div v-else>
      <MediaFrame :src="team.cover" :alt="`${team.name} cover`" class="h-56 w-full object-cover md:h-72" />
      <Container class="py-10">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-ice">Independent team</p>
        <h1 class="mt-2 text-4xl font-semibold tracking-tight">{{ team.name }}</h1>
        <p class="mt-2 text-muted">{{ team.location }}</p>
        <p class="mt-6 max-w-3xl text-sm leading-7 text-muted">{{ team.description || 'This team has not added a public description yet.' }}</p>
        <AppButton class="mt-6" to="/projects" variant="secondary">Browse projects</AppButton>
        <button v-if="error" type="button" class="mt-4 text-sm" @click="load">Try again</button>
      </Container>
    </div>
  </div>
</template>
