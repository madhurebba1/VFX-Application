<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { emailError, passwordError } from '@/utils/validate'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const remember = ref(true)
const form = reactive({ email: '', password: '' })
const errors = reactive({ email: '', password: '' })

function submit() {
  errors.email = emailError(form.email)
  errors.password = passwordError(form.password)
  if (errors.email || errors.password) return
  const result = auth.signIn(form.email, remember.value)
  ui.notify(result.restored ? `Welcome back, ${result.user.name}.` : 'Signed in to a preview session.')
  const requested = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
  const redirect = requested.startsWith('/') && !requested.startsWith('//') ? requested : '/'
  void router.push(redirect)
}

function logout() {
  auth.logout()
  ui.notify('Signed out of this preview.')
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
        <p class="mt-3 max-w-sm text-sm leading-6 text-zinc-300">Sign in to post a package or return to a profile you created in this preview.</p>
      </div>
    </div>
    <div class="px-4 py-14 sm:px-8 lg:px-12">
      <div class="mx-auto max-w-md">
        <h1 class="text-3xl font-semibold tracking-tight">Login</h1>
        <p class="mt-3 text-sm leading-6 text-muted">
          This is a frontend demonstration. Any valid email and a password of 8 or more characters will sign you in. A registered email restores that profile. Passwords are not stored.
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
          <AppButton type="submit" block>Login</AppButton>
          <p class="text-sm text-muted">
            New to the marketplace?
            <RouterLink to="/register" class="font-semibold text-foam hover:text-ice">Register</RouterLink>
          </p>
        </form>
      </div>
    </div>
  </section>
</template>
