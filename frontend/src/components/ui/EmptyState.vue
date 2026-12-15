<script setup lang="ts">
defineProps<{
  title: string
  text: string
}>()
</script>

<template>
  <div class="rounded-2xl border border-dashed border-line px-6 py-16 text-center">
    <h2 class="text-xl font-semibold tracking-tight">{{ title }}</h2>
    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-muted">{{ text }}</p>
    <div v-if="$slots.default" class="mt-6">
      <slot />
    </div>
  </div>
</template>
