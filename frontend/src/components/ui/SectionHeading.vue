<script setup lang="ts">
defineProps<{
  eyebrow?: string
  title: string
  text?: string
}>()
</script>

<template>
  <div class="max-w-3xl">
    <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-[0.18em] text-ice">{{ eyebrow }}</p>
    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-foam md:text-4xl">{{ title }}</h2>
    <p v-if="text" class="mt-4 text-base leading-7 text-muted md:text-lg">{{ text }}</p>
  </div>
</template>
