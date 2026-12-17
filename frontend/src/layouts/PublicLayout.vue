<script setup lang="ts">
import { ref } from 'vue'
import AppFooter from '@/components/layout/AppFooter.vue'
import AppHeader from '@/components/layout/AppHeader.vue'
import { apiError } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const resending = ref(false)

async function resend() {
  if (resending.value) return
  resending.value = true
  try {
    await auth.resendVerification()
    ui.notify('Verification email sent.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    resending.value = false
  }
}
</script>

<template>
  <div class="flex min-h-screen flex-col bg-ink text-foam">
    <AppHeader />
    <p v-if="auth.user && !auth.user.emailVerified" class="border-b border-line bg-card px-4 py-3 text-center text-sm text-muted">
      Verify your email before posting a project or sending a proposal.
      <button type="button" class="font-semibold text-foam disabled:opacity-50" :disabled="resending" @click="resend">
        {{ resending ? 'Sending…' : 'Resend verification email' }}
      </button>
    </p>
    <main id="content" class="flex-1">
      <RouterView />
    </main>
    <AppFooter />
  </div>
</template>
