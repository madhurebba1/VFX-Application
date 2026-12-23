<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { apiError, apiFieldErrors, http } from '@/services/http'
import { passwordError } from '@/utils/validate'

const route = useRoute()
const router = useRouter()
const submitting = ref(false)
const error = ref('')
const form = reactive({
  email: typeof route.query.email === 'string' ? route.query.email : '',
  token: typeof route.query.token === 'string' ? route.query.token : '',
  password: '',
  password_confirmation: '',
})

async function submit() {
  if (submitting.value) return
  error.value = passwordError(form.password)
  if (form.password !== form.password_confirmation) error.value = 'Passwords do not match.'
  if (error.value) return
  submitting.value = true
  try {
    await http.post('/api/v1/auth/reset-password', form)
    void router.push('/login')
  } catch (cause) {
    const fields = apiFieldErrors(cause)
    error.value = fields.email || fields.password || fields.token || apiError(cause)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section class="px-4 py-16">
    <form class="mx-auto grid max-w-md gap-4 rounded-2xl border border-line bg-card p-6" @submit.prevent="submit">
      <h1 class="text-3xl font-semibold tracking-tight">Reset password</h1>
      <AppField v-model="form.email" label="Email" type="email" required />
      <AppField v-model="form.password" label="New password" type="password" required />
      <AppField v-model="form.password_confirmation" label="Confirm password" type="password" required />
      <p v-if="error" class="text-sm text-muted">{{ error }}</p>
      <AppButton type="submit" :disabled="submitting">{{ submitting ? 'Saving…' : 'Update password' }}</AppButton>
    </form>
  </section>
</template>
