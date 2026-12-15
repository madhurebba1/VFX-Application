<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  tone?: 'default' | 'brand' | 'ice' | 'warn'
}>(), {
  tone: 'default',
})

const classes = computed(() => {
  const tones = {
    default: 'border-line bg-ink text-muted',
    brand: 'border-transparent bg-brand/15 text-violet-200',
    ice: 'border-transparent bg-ice/10 text-ice',
    warn: 'border-transparent bg-amber-400/10 text-amber-200',
  }
  return tones[props.tone]
})
</script>

<template>
  <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium" :class="classes">
    <slot />
  </span>
</template>
