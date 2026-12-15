<script setup lang="ts">
defineEmits<{
  reset: []
}>()
</script>

<template>
  <aside class="rounded-2xl border border-line bg-panel p-4">
    <div class="flex items-center justify-between gap-3 border-b border-line pb-3">
      <h2 class="text-sm font-semibold">Filters</h2>
      <button type="button" class="text-xs font-semibold text-brand hover:text-violet-300" @click="$emit('reset')">
        Reset
      </button>
    </div>
    <slot />
  </aside>
</template>
