<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = defineProps<{
  src: string
  alt: string
  eager?: boolean
}>()

const failed = ref(false)
const loaded = ref(false)
const fallback = '/fallback-frame.svg'

const displaySrc = computed(() => {
  if (!props.src || failed.value) return fallback
  return props.src
})

watch(() => props.src, () => {
  failed.value = false
  loaded.value = false
})

function onError() {
  failed.value = true
  loaded.value = true
}
</script>

<template>
  <div class="relative overflow-hidden bg-panel">
    <div v-if="!loaded" class="absolute inset-0 animate-pulse bg-card" aria-hidden="true" />
    <img
      :src="displaySrc"
      :alt="alt"
      :loading="eager ? 'eager' : 'lazy'"
      decoding="async"
      class="h-full w-full object-cover"
      @load="loaded = true"
      @error="onError"
    />
  </div>
</template>
