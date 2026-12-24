<script setup lang="ts">
import AppBadge from '@/components/ui/AppBadge.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { testimonials } from '@/data/content'
import { still } from '@/utils/media'

const portraits: Record<string, string> = { t1: still.maya, t2: still.arjun, t3: still.lena }
</script>

<template>
  <section class="bg-panel py-20 md:py-28">
    <Container>
      <SectionHeading eyebrow="Illustrative examples" title="Testimonials" text="These quotes are examples of the feedback the marketplace is built to earn. They are not statements from members." />
      <div class="mt-10 grid gap-4 lg:grid-cols-3">
        <figure v-for="item in testimonials" :key="item.id" class="flex h-full flex-col rounded-2xl border border-line bg-card p-6">
          <AppBadge tone="warn">Example</AppBadge>
          <blockquote class="mt-4 flex-1 text-base leading-7 text-foam">“{{ item.quote }}”</blockquote>
          <figcaption class="mt-6 flex items-center gap-3 text-sm">
            <img :src="portraits[item.id]" :alt="`${item.name} illustrative portrait`" class="size-11 rounded-full border border-line object-cover" loading="lazy">
            <span class="min-w-0">
              <span class="block font-semibold">{{ item.name }}</span>
              <span class="mt-1 block text-muted">{{ item.role }}, {{ item.organization }}</span>
            </span>
          </figcaption>
        </figure>
      </div>
    </Container>
  </section>
</template>
