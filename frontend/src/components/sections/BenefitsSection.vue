<script setup lang="ts">
import { Building, Clapperboard, Film, FolderKanban, MonitorPlay, Workflow } from '@lucide/vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { benefits } from '@/data/content'

const icons = [Film, Clapperboard, Building, Workflow, MonitorPlay, FolderKanban]
</script>

<template>
  <section class="bg-ink py-20 md:py-28">
    <Container>
      <SectionHeading eyebrow="Why RebbaStudio" title="Platform Benefits" text="A hiring floor organized the way a VFX production already thinks." />
      <div class="mt-10 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <article v-for="(benefit, index) in benefits" :key="benefit.title" class="rounded-2xl border border-line bg-panel p-6">
          <component :is="icons[index]" class="size-5 text-ice" />
          <h3 class="mt-4 text-lg font-semibold">{{ benefit.title }}</h3>
          <p class="mt-2 text-sm leading-6 text-muted">{{ benefit.text }}</p>
        </article>
      </div>
    </Container>
  </section>
</template>
