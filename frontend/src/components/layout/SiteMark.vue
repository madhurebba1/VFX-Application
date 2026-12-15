<script setup lang="ts">
defineProps<{
  compact?: boolean
}>()
</script>

<template>
  <span class="inline-flex items-center gap-2.5">
    <svg class="size-8 shrink-0" viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#8B5CF6" />
      <circle cx="16" cy="16" r="6.5" fill="none" stroke="#F8FAFC" stroke-width="1.6" />
      <circle cx="16" cy="16" r="2" fill="#22D3EE" />
      <path d="M16 6.5v3.2M16 22.3v3.2M6.5 16h3.2M22.3 16h3.2" stroke="#F8FAFC" stroke-width="1.4" stroke-linecap="round" />
    </svg>
    <span v-if="!compact" class="text-[15px] font-semibold tracking-tight text-foam">
      Rebba<span class="font-medium text-muted">Studio</span>
    </span>
  </span>
</template>
