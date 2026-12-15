<script setup lang="ts">
import { reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { submitContact } from '@/services/catalog'
import { useUiStore } from '@/stores/ui'
import { emailError, required } from '@/utils/validate'

const ui = useUiStore()
const sent = ref(false)
const submitting = ref(false)
const form = reactive({ name: '', email: '', subject: '', message: '' })
const errors = reactive<Record<string, string>>({})

const subjects = [
  { value: 'General', label: 'General' },
  { value: 'Talent membership', label: 'Talent membership' },
  { value: 'Studio listing', label: 'Studio listing' },
  { value: 'Production hiring', label: 'Production hiring' },
  { value: 'Press', label: 'Press' },
]

function reset() {
  sent.value = false
  form.name = ''
  form.email = ''
  form.subject = ''
  form.message = ''
}

async function submit() {
  errors.name = required(form.name, 'Full name')
  errors.email = emailError(form.email)
  errors.subject = required(form.subject, 'Subject')
  errors.message = form.message.trim().length < 20 ? 'Write a message of at least 20 characters.' : ''
  if (Object.values(errors).some(Boolean)) return
  submitting.value = true
  try {
    await submitContact({
      name: form.name.trim(),
      email: form.email.trim(),
      subject: form.subject,
      message: form.message.trim(),
    })
    sent.value = true
    ui.notify('Message accepted in this preview.')
  } catch (cause) {
    ui.notify(cause instanceof Error ? cause.message : 'Message could not be sent.', 'error')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="sent" class="rounded-2xl border border-line bg-card p-8" role="status">
    <h2 class="text-2xl font-semibold tracking-tight">Message received</h2>
    <p class="mt-3 text-sm leading-6 text-muted">
      This preview accepted your note. When the Laravel API is connected, it will be delivered to the RebbaStudio desk.
    </p>
    <AppButton class="mt-6" type="button" variant="secondary" @click="reset">Send another message</AppButton>
  </div>
  <form v-else class="space-y-5 rounded-2xl border border-line bg-card p-6 md:p-8" @submit.prevent="submit">
    <AppField v-model="form.name" label="Full name" required :error="errors.name" autocomplete="name" />
    <AppField v-model="form.email" label="Email" type="email" required :error="errors.email" autocomplete="email" />
    <AppField v-model="form.subject" label="Subject" :options="subjects" placeholder="Select a subject" required :error="errors.subject" />
    <AppField v-model="form.message" label="Message" multiline required :error="errors.message" placeholder="How can the studio help?" />
    <AppButton type="submit" :disabled="submitting">{{ submitting ? 'Sending…' : 'Submit' }}</AppButton>
  </form>
</template>
