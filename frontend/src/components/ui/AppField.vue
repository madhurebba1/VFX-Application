<script setup lang="ts">
import { computed, useId } from 'vue'

const props = withDefaults(defineProps<{
  label: string
  type?: string
  placeholder?: string
  error?: string
  hint?: string
  multiline?: boolean
  rows?: number
  options?: Array<{ value: string; label: string }>
  required?: boolean
  autocomplete?: string
}>(), {
  type: 'text',
  rows: 5,
  required: false,
})

const model = defineModel<string>({ default: '' })
const id = useId()
const errorId = `${id}-error`
const hintId = `${id}-hint`
const describedBy = computed(() => (props.error ? errorId : props.hint ? hintId : undefined))
const fieldClass = 'w-full rounded-xl border border-line bg-ink px-3.5 py-3 text-base text-foam outline-none transition placeholder:text-zinc-500 focus:border-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand'
</script>

<template>
  <div>
    <label :for="id" class="mb-2 block text-sm font-medium text-foam">
      {{ label }}
      <span v-if="required" class="text-brand">*</span>
    </label>
    <textarea
      v-if="multiline"
      :id="id"
      v-model="model"
      :rows="rows"
      :placeholder="placeholder"
      :required="required"
      :aria-invalid="Boolean(error)"
      :aria-describedby="describedBy"
      :class="fieldClass"
    />
    <select
      v-else-if="options"
      :id="id"
      v-model="model"
      :required="required"
      :aria-invalid="Boolean(error)"
      :aria-describedby="describedBy"
      :class="fieldClass"
    >
      <option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
      <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
    </select>
    <input
      v-else
      :id="id"
      v-model="model"
      :type="type"
      :placeholder="placeholder"
      :required="required"
      :autocomplete="autocomplete"
      :aria-invalid="Boolean(error)"
      :aria-describedby="describedBy"
      :class="fieldClass"
    />
    <p v-if="error" :id="errorId" role="alert" class="mt-1.5 text-sm text-red-300">{{ error }}</p>
    <p v-else-if="hint" :id="hintId" class="mt-1.5 text-sm text-muted">{{ hint }}</p>
  </div>
</template>
