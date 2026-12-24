<script setup lang="ts">
import { computed } from 'vue'
import { isDemoCatalog } from '@/data/demoCatalog'
import ProjectCard from '@/components/cards/ProjectCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchProjects } from '@/services/catalog'

const { data } = useAsyncData(fetchProjects)
const featured = computed(() => (data.value ?? []).slice(0, 3))
const showingDemo = computed(() => isDemoCatalog(featured.value))
</script>

<template>
  <section class="bg-panel py-20 md:py-28">
    <Container>
      <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
        <SectionHeading eyebrow="Open work" title="Featured Projects" text="Shot packages currently on the board, from feature FX to commercial product films." />
        <AppButton to="/projects" variant="secondary">Explore Projects</AppButton>
      </div>
      <p v-if="showingDemo" class="mt-5 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative demo content — sample profiles and work, not verified members or live opportunities.</p>
      <div class="mt-10 grid gap-5 lg:grid-cols-3">
        <ProjectCard v-for="project in featured" :key="project.id" :project="project" />
      </div>
    </Container>
  </section>
</template>
