<script setup lang="ts">
import { computed } from 'vue'
import ProjectCard from '@/components/cards/ProjectCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { projects as seed } from '@/data/projects'
import { useMarketplaceStore } from '@/stores/marketplace'

const market = useMarketplaceStore()
const featured = computed(() => [...market.postedProjects, ...seed].slice(0, 3))
</script>

<template>
  <section class="bg-panel py-20 md:py-28">
    <Container>
      <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
        <SectionHeading eyebrow="Open work" title="Featured Projects" text="Shot packages currently on the board, from feature FX to commercial product films." />
        <AppButton to="/projects" variant="secondary">Explore Projects</AppButton>
      </div>
      <div class="mt-10 grid gap-5 lg:grid-cols-3">
        <ProjectCard v-for="project in featured" :key="project.id" :project="project" />
      </div>
    </Container>
  </section>
</template>
