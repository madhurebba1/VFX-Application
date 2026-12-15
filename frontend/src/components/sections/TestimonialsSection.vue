<script setup lang="ts">
import AppBadge from '@/components/ui/AppBadge.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { testimonials } from '@/data/content'
</script>

<template>
  <section class="bg-panel py-20 md:py-28">
    <Container>
      <SectionHeading eyebrow="Sample voices" title="Testimonials" text="Demo content for presentation. These quotes illustrate the kind of feedback the marketplace is built to earn." />
      <div class="mt-10 grid gap-4 lg:grid-cols-3">
        <figure v-for="item in testimonials" :key="item.id" class="flex h-full flex-col rounded-2xl border border-line bg-card p-6">
          <AppBadge tone="warn">Demo</AppBadge>
          <blockquote class="mt-4 flex-1 text-base leading-7 text-foam">“{{ item.quote }}”</blockquote>
          <figcaption class="mt-6 text-sm">
            <span class="block font-semibold">{{ item.name }}</span>
            <span class="mt-1 block text-muted">{{ item.role }}, {{ item.organization }}</span>
          </figcaption>
        </figure>
      </div>
    </Container>
  </section>
</template>
