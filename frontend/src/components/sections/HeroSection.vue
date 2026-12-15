<script setup lang="ts">
import { computed } from 'vue'
import { ArrowUpRight } from '@lucide/vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import { projects as seed } from '@/data/projects'
import { useMarketplaceStore } from '@/stores/marketplace'
import { still } from '@/utils/media'

const market = useMarketplaceStore()
const openProjects = computed(() => [...market.postedProjects, ...seed].slice(0, 3))
</script>

<template>
  <section class="relative isolate overflow-hidden">
    <img
      :src="still.set"
      alt=""
      class="hero-drift absolute inset-0 -z-20 h-full w-full object-cover"
    />
    <div class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,rgba(11,11,16,0.94)_0%,rgba(11,11,16,0.86)_48%,rgba(11,11,16,0.72)_100%)]" />
    <Container class="grid min-h-[calc(100vh-4rem)] items-center gap-12 py-16 lg:grid-cols-[1.15fr_0.85fr] lg:py-20">
      <div>
        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-ice">RebbaStudio · VFX Marketplace</p>
        <h1 class="mt-5 max-w-3xl text-4xl font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl lg:leading-[1.05]">
          The VFX Industry. One Creative Marketplace.
        </h1>
        <p class="mt-6 max-w-xl text-lg leading-8 text-zinc-300">
          Connecting VFX studios with exceptional creative talent to bring extraordinary visual experiences to life.
        </p>
        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
          <AppButton to="/talent" size="lg">Explore VFX Talent</AppButton>
          <AppButton to="/projects" size="lg" variant="secondary">Explore Projects</AppButton>
        </div>
        <p class="mt-8 text-sm tracking-wide text-muted">Feature film · Episodic · Commercial · Real-time · Finishing</p>
      </div>
      <aside class="rounded-2xl border border-line bg-ink/80 p-5 backdrop-blur-md sm:p-6">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Open on the board</p>
        <ul class="mt-2 divide-y divide-line">
          <li v-for="project in openProjects" :key="project.id">
            <RouterLink :to="`/projects/${project.slug}`" class="flex items-start justify-between gap-4 py-4">
              <span class="min-w-0">
                <span class="block text-xs font-medium text-ice">{{ project.category }}</span>
                <span class="mt-1 block font-semibold">{{ project.title }}</span>
                <span class="mt-1 block text-sm text-muted">{{ project.organization }}</span>
              </span>
              <ArrowUpRight class="mt-1 size-4 shrink-0 text-muted" />
            </RouterLink>
          </li>
        </ul>
        <RouterLink to="/projects" class="mt-2 inline-flex text-sm font-semibold text-foam hover:text-ice">All open projects</RouterLink>
      </aside>
    </Container>
  </section>
</template>
