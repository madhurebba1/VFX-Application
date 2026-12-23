<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { apiError, apiFieldErrors } from '@/services/http'
import { emailError, passwordError } from '@/utils/validate'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const remember = ref(true)
const submitting = ref(false)
const form = reactive({ email: '', password: '' })
const errors = reactive({ email: '', password: '' })

async function submit() {
  if (submitting.value) return
  errors.email = emailError(form.email)
  errors.password = passwordError(form.password)
  if (errors.email || errors.password) return
  submitting.value = true
  try {
    const next = await auth.login(form.email, form.password, remember.value)
    ui.notify(next.emailVerified ? `Welcome back, ${next.name}.` : `Welcome back, ${next.name}. Verify your email before posting or proposing.`)
    const invitation = typeof route.query.invitation === 'string' ? route.query.invitation : ''
    if (invitation) {
      try {
        const { acceptInvitation } = await import('@/services/dashboard')
        await acceptInvitation(invitation)
        ui.notify('Invitation accepted.')
      } catch (cause) {
        ui.notify(apiError(cause), 'error')
      }
    }
    const requested = typeof route.query.redirect === 'string' ? route.query.redirect : '/dashboard'
    const redirect = requested.startsWith('/') && !requested.startsWith('//') ? requested : '/dashboard'
    void router.push(redirect)
  } catch (cause) {
    const fields = apiFieldErrors(cause)
    errors.email = fields.email ?? ''
    errors.password = fields.password ?? ''
    if (!errors.email && !errors.password) errors.email = apiError(cause)
  } finally {
    submitting.value = false
  }
}

async function logout() {
  await auth.logout()
  ui.notify('Signed out.')
}
</script>

<template>
  <section class="grid lg:grid-cols-2">
    <div class="relative hidden min-h-[560px] overflow-hidden border-r border-line lg:block">
      <img
        src="https://images.unsplash.com/photo-1485846234645-a62644f84728?auto=format&fit=crop&w=1400&q=75"
        alt=""
        class="absolute inset-0 h-full w-full object-cover"
      />
      <div class="absolute inset-0 bg-ink/75" />
      <div class="relative flex h-full flex-col justify-end p-10">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-ice">RebbaStudio</p>
        <p class="mt-4 max-w-md text-3xl font-semibold tracking-tight">Create Beyond Reality.</p>
        <p class="mt-3 max-w-sm text-sm leading-6 text-zinc-300">Sign in to post a package or return to your marketplace profile.</p>
      </div>
    </div>
    <div class="px-4 py-14 sm:px-8 lg:px-12">
      <div class="mx-auto max-w-md">
        <h1 class="text-3xl font-semibold tracking-tight">Login</h1>
        <p class="mt-3 text-sm leading-6 text-muted">
          Sign in with the email and password for your RebbaStudio account.
        </p>
        <div v-if="auth.user" class="mt-6 rounded-2xl border border-line bg-card p-5">
          <p class="text-sm">You are signed in as <span class="font-semibold">{{ auth.user.name }}</span>.</p>
          <div class="mt-4 flex gap-3">
            <AppButton to="/" size="sm">Continue</AppButton>
            <AppButton type="button" size="sm" variant="secondary" @click="logout">Log out</AppButton>
          </div>
        </div>
        <form v-else class="mt-8 space-y-5" @submit.prevent="submit">
          <AppField v-model="form.email" label="Email" type="email" autocomplete="email" required :error="errors.email" />
          <AppField v-model="form.password" label="Password" type="password" autocomplete="current-password" required :error="errors.password" />
          <div class="flex items-center justify-between gap-3 text-sm">
            <label class="inline-flex items-center gap-2">
              <input v-model="remember" type="checkbox" class="size-4 accent-violet-500" />
              Remember me
            </label>
            <RouterLink to="/forgot-password" class="font-semibold text-ice hover:text-foam">Forgot password</RouterLink>
          </div>
          <AppButton type="submit" block :disabled="submitting">{{ submitting ? 'Signing in…' : 'Login' }}</AppButton>
          <p class="text-sm text-muted">
            New to the marketplace?
            <RouterLink to="/register" class="font-semibold text-foam hover:text-ice">Register</RouterLink>
          </p>
        </form>
      </div>
    </div>
  </section>
</template>
