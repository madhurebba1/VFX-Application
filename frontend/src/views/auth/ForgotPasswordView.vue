<script setup lang="ts">
import { ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { emailError } from '@/utils/validate'

const email = ref('')
const error = ref('')
const sent = ref(false)

function submit() {
  error.value = emailError(email.value)
  if (error.value) return
  sent.value = true
}
</script>

<template>
  <section class="px-4 py-16">
    <div class="mx-auto max-w-md rounded-2xl border border-line bg-card p-6 md:p-8">
      <h1 class="text-3xl font-semibold tracking-tight">Forgot password</h1>
      <p class="mt-3 text-sm leading-6 text-muted">
        Password reset is demonstrated here. The preview does not email a link or store passwords.
      </p>
      <div v-if="sent" class="mt-6 space-y-4" role="status">
        <p class="text-sm leading-6 text-muted">
          If this were connected to the account service, a reset link would be sent to {{ email }}.
        </p>
        <AppButton to="/login" variant="secondary">Back to login</AppButton>
      </div>
      <form v-else class="mt-6 space-y-5" @submit.prevent="submit">
        <AppField v-model="email" label="Email" type="email" autocomplete="email" required :error="error" />
        <AppButton type="submit" block>Send reset link</AppButton>
        <RouterLink to="/login" class="block text-sm font-semibold text-foam hover:text-ice">Return to login</RouterLink>
      </form>
    </div>
  </section>
</template>
