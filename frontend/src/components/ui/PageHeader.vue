<script setup lang="ts">
import Container from '@/components/ui/Container.vue'

defineProps<{
  eyebrow: string
  title: string
  text: string
}>()
</script>

<template>
  <section class="border-b border-line bg-panel">
    <Container class="py-14 md:py-16">
      <p class="text-xs font-semibold uppercase tracking-[0.18em] text-ice">{{ eyebrow }}</p>
      <h1 class="mt-3 max-w-4xl text-4xl font-semibold tracking-tight md:text-5xl">{{ title }}</h1>
      <p class="mt-4 max-w-2xl text-base leading-7 text-muted md:text-lg">{{ text }}</p>
    </Container>
  </section>
</template>
