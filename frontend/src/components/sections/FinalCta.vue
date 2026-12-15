<script setup lang="ts">
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
</script>

<template>
  <section class="bg-ink py-20 md:py-28">
    <Container>
      <div class="rounded-3xl border border-line bg-panel px-6 py-12 md:px-12 md:py-16">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-ice">Start a package</p>
        <h2 class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight md:text-5xl">Bring Your Next VFX Project to Life.</h2>
        <p class="mt-4 max-w-2xl text-base leading-7 text-muted">Find a compositor, a creature team, or a studio that already speaks the schedule. Or join and put your reel where productions are looking.</p>
        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
          <AppButton to="/talent" size="lg">Find VFX Talent</AppButton>
          <AppButton to="/register" size="lg" variant="secondary">Join RebbaStudio</AppButton>
        </div>
      </div>
    </Container>
  </section>
</template>
