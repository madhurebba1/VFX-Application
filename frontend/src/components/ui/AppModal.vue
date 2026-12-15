<script setup lang="ts">
import { onMounted, onUnmounted, useId, watch } from 'vue'
import { X } from '@lucide/vue'

const props = defineProps<{
  open: boolean
  title: string
}>()

const emit = defineEmits<{
  close: []
}>()

const titleId = useId()

function onKey(event: KeyboardEvent) {
  if (event.key === 'Escape' && props.open) emit('close')
}

watch(() => props.open, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => {
  window.removeEventListener('keydown', onKey)
  document.body.style.overflow = ''
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-center">
      <button type="button" class="absolute inset-0 bg-black/70" aria-label="Close dialog" @click="emit('close')" />
      <div
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        class="relative z-10 max-h-[90vh] w-full max-w-lg overflow-auto rounded-2xl border border-line bg-panel p-6 shadow-2xl"
      >
        <div class="mb-5 flex items-start justify-between gap-4">
          <h2 :id="titleId" class="text-xl font-semibold tracking-tight">{{ title }}</h2>
          <button type="button" class="rounded-full p-1 text-muted hover:text-foam" aria-label="Close" @click="emit('close')">
            <X class="size-5" />
          </button>
        </div>
        <slot />
      </div>
    </div>
  </Teleport>
</template>
