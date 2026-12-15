<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'

const organizations = [
  'Publish a VFX project.',
  'Discover and review talent proposals.',
  'Hire professionals and manage production.',
]

const providers = [
  'Create a professional profile.',
  'Discover and apply for projects.',
  'Complete assignments and showcase your work.',
]
</script>

<template>
  <section id="how-it-works" class="bg-panel py-20 md:py-28">
    <Container>
      <SectionHeading eyebrow="Process" title="How It Works" text="Two paths, one production floor. Organizations hire. Providers take the work and show the result." />
      <div class="mt-10 grid gap-5 lg:grid-cols-2">
        <article class="rounded-2xl border border-line bg-card p-6 md:p-8">
          <h3 class="text-xl font-semibold">For Organizations</h3>
          <ol class="mt-6 space-y-5">
            <li v-for="(step, index) in organizations" :key="step" class="flex gap-4">
              <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-sm font-semibold text-white">{{ index + 1 }}</span>
              <p class="pt-1 text-base text-foam">{{ step }}</p>
            </li>
          </ol>
        </article>
        <article class="rounded-2xl border border-line bg-card p-6 md:p-8">
          <h3 class="text-xl font-semibold">For Providers</h3>
          <ol class="mt-6 space-y-5">
            <li v-for="(step, index) in providers" :key="step" class="flex gap-4">
              <span class="grid size-8 shrink-0 place-items-center rounded-full border border-line text-sm font-semibold">{{ index + 1 }}</span>
              <p class="pt-1 text-base text-foam">{{ step }}</p>
            </li>
          </ol>
        </article>
      </div>
    </Container>
  </section>
</template>
