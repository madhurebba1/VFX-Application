<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import { apiError } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const status = ref<'verified' | 'expired' | 'invalid' | 'missing'>('missing')
const resending = ref(false)

onMounted(async () => {
  const value = new URLSearchParams(window.location.search).get('status')
  status.value = value === 'verified' || value === 'expired' || value === 'invalid' ? value : 'missing'
  if (status.value === 'verified') {
    try {
      await auth.refresh()
    } catch {
      // The link already verified the account. The next sign-in reads that state.
    }
  }
})

async function resend() {
  if (resending.value) return
  resending.value = true
  try {
    await auth.resendVerification()
    ui.notify('Verification email queued. If it does not arrive, resend it from this page.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    resending.value = false
  }
}
</script>

<template>
  <section class="px-4 py-16">
    <div class="mx-auto max-w-md rounded-2xl border border-line bg-card p-6 md:p-8">
      <h1 class="text-3xl font-semibold tracking-tight">Email verification</h1>
      <p v-if="status === 'verified'" class="mt-3 text-sm leading-6 text-muted" role="status">
        Your email is verified. You can post projects, send proposals, and deliver work.
      </p>
      <p v-else-if="status === 'expired'" class="mt-3 text-sm leading-6 text-muted" role="alert">
        This verification link has expired. Sign in and send a new one.
      </p>
      <p v-else-if="status === 'invalid'" class="mt-3 text-sm leading-6 text-muted" role="alert">
        This verification link is invalid. Request a new email from your account.
      </p>
      <p v-else class="mt-3 text-sm leading-6 text-muted">
        Open the verification link from the email sent after registration. If the message does not arrive, sign in and resend it. Local development writes that message to the Laravel log when mail is set to log, and a queue worker must be running when the queue driver is database.
      </p>
      <div class="mt-6 flex flex-wrap gap-3">
        <AppButton v-if="status === 'verified'" to="/">Continue</AppButton>
        <AppButton v-else to="/login" variant="secondary">Login</AppButton>
        <button
          v-if="auth.user && status !== 'verified'"
          type="button"
          class="rounded-full border border-line px-5 py-2.5 text-sm font-semibold"
          :disabled="resending"
          @click="resend"
        >
          {{ resending ? 'Sending…' : 'Resend verification email' }}
        </button>
      </div>
    </div>
  </section>
</template>
