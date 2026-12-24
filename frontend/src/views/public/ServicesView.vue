<script setup lang="ts">
import { computed } from 'vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchServices } from '@/services/catalog'

const { data, loading, error, load } = useAsyncData(fetchServices)
const services = computed(() => data.value ?? [])
const showingDemo = computed(() => services.value.length > 0 && services.value.every((service) => ['3d-modelling', 'texturing-and-shading', 'rigging', 'animation', 'vfx-compositing', 'rotoscoping', 'matchmoving', 'fx-simulation', 'character-creation', 'environment-design', 'motion-graphics', 'cgi-advertising'].includes(service.slug)))
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Disciplines"
      title="VFX Services"
      text="RebbaStudio lists the work productions actually commission — modelling through finishing — with the tools and examples that belong to each."
    />
    <Container class="py-10 md:py-14">
      <p v-if="showingDemo" class="mb-6 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative service examples — sample VFX briefs and toolsets, not active client orders.</p>
      <div v-if="loading" class="grid gap-4">
        <SkeletonCard v-for="index in 3" :key="index" />
      </div>
      <EmptyState v-else-if="error" title="Services could not be loaded" :text="error">
        <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="load">Try again</button>
      </EmptyState>
      <div v-else class="space-y-16">
        <nav class="flex gap-2 overflow-auto pb-2" aria-label="Services">
          <a v-for="service in services" :key="service.slug" :href="`#${service.slug}`" class="shrink-0 rounded-full border border-line px-3 py-1.5 text-sm text-muted hover:text-foam">
            {{ service.name }}
          </a>
        </nav>
        <article
          v-for="(service, index) in services"
          :id="service.slug"
          :key="service.slug"
          class="grid items-center gap-8 border-t border-line pt-12 lg:grid-cols-2"
        >
          <MediaFrame
            :src="service.image"
            :alt="service.name"
            class="aspect-[16/10] rounded-2xl border border-line"
            :class="index % 2 === 1 ? 'lg:order-2' : ''"
          />
          <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-ice">Service</p>
            <h2 class="mt-2 text-3xl font-semibold tracking-tight">{{ service.name }}</h2>
            <p class="mt-3 text-lg text-foam">{{ service.summary }}</p>
            <p class="mt-4 text-sm leading-7 text-muted">{{ service.description }}</p>
            <h3 class="mt-6 text-sm font-semibold uppercase tracking-[0.14em] text-muted">Examples</h3>
            <ul class="mt-3 space-y-2 text-sm text-foam">
              <li v-for="example in service.examples" :key="example">{{ example }}</li>
            </ul>
            <h3 class="mt-6 text-sm font-semibold uppercase tracking-[0.14em] text-muted">Typical tools</h3>
            <ul class="mt-3 flex flex-wrap gap-2">
              <li v-for="tool in service.tools" :key="tool" class="rounded-full bg-card px-3 py-1 text-xs text-muted">{{ tool }}</li>
            </ul>
            <RouterLink :to="{ path: '/projects', query: { category: service.name } }" class="mt-6 inline-flex text-sm font-semibold text-foam hover:text-ice">
              View {{ service.name }} projects
            </RouterLink>
          </div>
        </article>
      </div>
    </Container>
  </div>
</template>
