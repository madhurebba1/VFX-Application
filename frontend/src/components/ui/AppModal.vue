<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue'
import { X } from '@lucide/vue'
import { lockScroll, unlockScroll } from '@/utils/scrollLock'

const props = defineProps<{
  open: boolean
  title: string
}>()

const emit = defineEmits<{
  close: []
}>()

const titleId = useId()
const panel = ref<HTMLElement | null>(null)
let previousFocus: HTMLElement | null = null

function focusable() {
  return [...(panel.value?.querySelectorAll<HTMLElement>('a[href], button, input, textarea, select, [tabindex]:not([tabindex="-1"])') ?? [])]
    .filter((element) => !element.hasAttribute('disabled'))
}

function onKey(event: KeyboardEvent) {
  if (!props.open) return
  if (event.key === 'Escape') {
    emit('close')
    return
  }
  if (event.key !== 'Tab') return
  const items = focusable()
  if (!items.length) return
  const first = items[0]
  const last = items[items.length - 1]
  if (!first || !last) return
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

watch(() => props.open, async (open) => {
  if (open) {
    lockScroll('modal')
    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null
    await nextTick()
    ;(focusable()[0] ?? panel.value)?.focus()
  } else {
    unlockScroll('modal')
    previousFocus?.focus()
    previousFocus = null
  }
})

onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => {
  window.removeEventListener('keydown', onKey)
  unlockScroll('modal')
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-center">
      <button type="button" class="absolute inset-0 bg-black/70" aria-label="Close dialog" @click="emit('close')" />
      <div
        ref="panel"
        role="dialog"
        aria-modal="true"
        tabindex="-1"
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
