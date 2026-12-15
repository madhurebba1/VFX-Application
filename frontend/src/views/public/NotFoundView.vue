<script setup lang="ts">
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
</script>

<template>
  <Container class="py-24 text-center">
    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-ice">404</p>
    <h1 class="mt-3 text-4xl font-semibold tracking-tight">This page is not on the floor.</h1>
    <p class="mx-auto mt-4 max-w-md text-sm leading-6 text-muted">The link does not match a public RebbaStudio page. Head back to the marketplace.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
      <AppButton to="/">Home</AppButton>
      <AppButton to="/projects" variant="secondary">Explore Projects</AppButton>
    </div>
  </Container>
</template>
