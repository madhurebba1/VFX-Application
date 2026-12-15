<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
</script>

<template>
  <section class="bg-ink py-20 md:py-28">
    <Container class="grid items-start gap-12 lg:grid-cols-[1.1fr_0.9fr]">
      <SectionHeading
        eyebrow="The platform"
        title="Where Creative Vision Meets VFX Excellence."
        text="RebbaStudio connects studios, production companies, and independent VFX professionals around the work itself: shots, software, reels, and delivery. Organizations publish packages. Artists, teams, and facilities answer with the discipline they actually practice."
      />
      <div class="grid gap-4">
        <article class="rounded-2xl border border-line bg-panel p-6">
          <h3 class="text-lg font-semibold">For productions</h3>
          <p class="mt-2 text-sm leading-6 text-muted">Publish a package, review proposals from people already working in that department, and keep the brief attached to budget, deadline, and deliverables.</p>
        </article>
        <article class="rounded-2xl border border-line bg-panel p-6">
          <h3 class="text-lg font-semibold">For talent and studios</h3>
          <p class="mt-2 text-sm leading-6 text-muted">Present a profile shaped by showreel, software, and credits. Discover projects that match a department instead of a generic skills tag.</p>
        </article>
        <article class="rounded-2xl border border-line bg-panel p-6">
          <h3 class="text-lg font-semibold">One industry network</h3>
          <p class="mt-2 text-sm leading-6 text-muted">Feature, episodic, commercial, and real-time work share the same floor — compositing, FX, layout, animation, environments, and finishing.</p>
        </article>
      </div>
    </Container>
  </section>
</template>
