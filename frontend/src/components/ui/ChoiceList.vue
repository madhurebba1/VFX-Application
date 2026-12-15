<script setup lang="ts">
defineProps<{
  label: string
  options: Array<{ value: string; label: string }>
}>()

const model = defineModel<string>({ required: true })
</script>

<template>
  <fieldset class="border-b border-line py-4 last:border-b-0">
    <legend class="mb-2 text-xs font-semibold uppercase tracking-[0.16em] text-muted">{{ label }}</legend>
    <div class="flex max-h-52 flex-col gap-0.5 overflow-auto pr-1" role="radiogroup" :aria-label="label">
      <button
        v-for="option in options"
        :key="option.value"
        type="button"
        role="radio"
        :aria-checked="model === option.value"
        class="rounded-lg px-2.5 py-1.5 text-left text-sm transition"
        :class="model === option.value ? 'bg-ink text-foam' : 'text-muted hover:bg-ink/70 hover:text-foam'"
        @click="model = option.value"
      >
        {{ option.label }}
      </button>
    </div>
  </fieldset>
</template>
