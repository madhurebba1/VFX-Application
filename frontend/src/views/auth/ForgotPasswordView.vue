<script setup lang="ts">
import { ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { apiError, http } from '@/services/http'
import { emailError } from '@/utils/validate'

const email = ref('')
const error = ref('')
const sent = ref(false)
const submitting = ref(false)

async function submit() {
  if (submitting.value) return
  error.value = emailError(email.value)
  if (error.value) return
  submitting.value = true
  try {
    await http.post('/api/v1/auth/forgot-password', { email: email.value.trim() })
    sent.value = true
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section class="px-4 py-16">
    <div class="mx-auto max-w-md rounded-2xl border border-line bg-card p-6 md:p-8">
      <h1 class="text-3xl font-semibold tracking-tight">Forgot password</h1>
      <p class="mt-3 text-sm leading-6 text-muted">
        Enter the email on your account. If it is registered, a reset link will be sent.
      </p>
      <div v-if="sent" class="mt-6 space-y-4" role="status">
        <p class="text-sm leading-6 text-muted">
          If that email is registered, a reset link has been sent to {{ email }}.
        </p>
        <AppButton to="/login" variant="secondary">Back to login</AppButton>
      </div>
      <form v-else class="mt-6 space-y-5" @submit.prevent="submit">
        <AppField v-model="email" label="Email" type="email" autocomplete="email" required :error="error" />
        <AppButton type="submit" block :disabled="submitting">{{ submitting ? 'Sending…' : 'Send reset link' }}</AppButton>
        <RouterLink to="/login" class="block text-sm font-semibold text-foam hover:text-ice">Return to login</RouterLink>
      </form>
    </div>
  </section>
</template>
