<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import { apiError, http } from '@/services/http'
import { useAuthStore } from '@/stores/auth'

interface MeResponse {
  id: number
  name: string
  email?: string
  account_type: string
  email_verified: boolean
  title?: string | null
  location?: string | null
  avatar_url?: string | null
  provider_profile?: {
    slug: string
    title: string
    bio?: string | null
    short_description?: string | null
    location?: string | null
  } | null
  organizations?: Array<{
    id: number
    name: string
    slug: string
    type?: string
    location?: string | null
    website?: string | null
    studio_profile?: { headline?: string | null; about?: string | null; location?: string | null } | null
  }>
}

const auth = useAuthStore()
const loading = ref(true)
const saving = ref(false)
const passwordSaving = ref(false)
const resending = ref(false)
const uploading = ref(false)
const message = ref('')
const error = ref('')
const profile = ref<MeResponse | null>(null)

const form = reactive({
  name: '',
  email: '',
  title: '',
  location: '',
  bio: '',
  currentEmailPassword: '',
})

const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})

const accountLabel = computed(() => {
  const labels: Record<string, string> = {
    freelancer: 'Freelancer',
    independent_team: 'Independent team',
    vfx_studio: 'VFX studio',
    production_company: 'Production company',
    admin: 'Administrator',
  }
  return labels[profile.value?.account_type ?? ''] ?? profile.value?.account_type ?? ''
})

const organization = computed(() => profile.value?.organizations?.[0] ?? null)
const canProvide = computed(() => ['freelancer', 'independent_team', 'vfx_studio'].includes(profile.value?.account_type ?? ''))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await http.get<{ data: MeResponse }>('/api/v1/users/me')
    profile.value = response.data.data
    form.name = profile.value.name
    form.email = profile.value.email ?? ''
    form.title = profile.value.title ?? profile.value.provider_profile?.title ?? ''
    form.location = profile.value.location ?? profile.value.provider_profile?.location ?? ''
    form.bio = profile.value.provider_profile?.bio ?? ''
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function saveProfile() {
  if (saving.value) return
  saving.value = true
  message.value = ''
  error.value = ''
  try {
    const payload: Record<string, string> = {
      name: form.name.trim(),
      title: form.title.trim(),
      location: form.location.trim(),
    }
    if (form.email.trim() !== (profile.value?.email ?? '')) {
      payload.email = form.email.trim()
      payload.current_password = form.currentEmailPassword
    }
    const response = await http.put<{ data: MeResponse; message: string }>('/api/v1/users/me', payload)
    if (canProvide.value && profile.value?.email_verified) {
      await http.put('/api/v1/provider-profile', {
        title: form.title.trim() || form.name.trim(),
        location: form.location.trim(),
        bio: form.bio.trim(),
      })
    }
    profile.value = response.data.data
    await auth.refresh()
    form.currentEmailPassword = ''
    message.value = response.data.message
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    saving.value = false
  }
}

async function savePassword() {
  if (passwordSaving.value) return
  passwordSaving.value = true
  message.value = ''
  error.value = ''
  try {
    const response = await http.put<{ message: string }>('/api/v1/users/me/password', passwordForm)
    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
    message.value = response.data.message
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    passwordSaving.value = false
  }
}

async function resend() {
  if (resending.value) return
  resending.value = true
  error.value = ''
  try {
    await auth.resendVerification()
    message.value = 'Verification email sent.'
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    resending.value = false
  }
}

async function uploadPhoto(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || uploading.value) return
  uploading.value = true
  error.value = ''
  try {
    const body = new FormData()
    body.append('file', file)
    body.append('category', profile.value?.account_type === 'vfx_studio' ? 'studio_logo' : 'profile_image')
    await http.post('/api/v1/media', body)
    await load()
    message.value = 'Profile image updated.'
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    uploading.value = false
    input.value = ''
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <Container class="py-10">
    <h1 class="text-3xl font-semibold">Account settings</h1>
    <p class="mt-2 text-sm text-muted">Update your own account. Account type stays fixed.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading account…</p>
    <p v-else-if="error && !profile" class="mt-6 text-sm text-red-300">{{ error }}</p>

    <div v-else-if="profile" class="mt-8 grid gap-6">
      <section class="rounded-2xl border border-line bg-card p-5">
        <h2 class="text-xl font-semibold">Personal information</h2>
        <div class="mt-4 flex items-center gap-4">
          <MediaFrame :src="profile.avatar_url || ''" :alt="profile.name" class="size-20 rounded-2xl" />
          <label class="text-sm">
            Profile image
            <input type="file" accept="image/jpeg,image/png,image/webp" class="mt-2 block text-sm" :disabled="uploading" @change="uploadPhoto" />
          </label>
        </div>
        <form class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="saveProfile">
          <label class="text-sm">Full name<input v-model="form.name" required class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label class="text-sm">Email address<input v-model="form.email" type="email" required class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label class="text-sm">Title<input v-model="form.title" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label class="text-sm">Location<input v-model="form.location" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label v-if="form.email !== profile.email" class="text-sm md:col-span-2">Current password to change email<input v-model="form.currentEmailPassword" type="password" required class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label v-if="canProvide" class="text-sm md:col-span-2">Profile information<textarea v-model="form.bio" rows="4" class="mt-2 w-full rounded-xl border border-line bg-panel px-3 py-2" /></label>
          <div class="md:col-span-2">
            <AppButton type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save profile' }}</AppButton>
          </div>
        </form>
      </section>

      <section class="rounded-2xl border border-line bg-card p-5">
        <h2 class="text-xl font-semibold">Security</h2>
        <form class="mt-4 grid gap-4 md:grid-cols-2" @submit.prevent="savePassword">
          <label class="text-sm md:col-span-2">Current password<input v-model="passwordForm.current_password" type="password" required class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label class="text-sm">New password<input v-model="passwordForm.password" type="password" required minlength="8" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <label class="text-sm">Confirm new password<input v-model="passwordForm.password_confirmation" type="password" required minlength="8" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" /></label>
          <div class="md:col-span-2">
            <AppButton type="submit" :disabled="passwordSaving">{{ passwordSaving ? 'Updating…' : 'Change password' }}</AppButton>
          </div>
        </form>
      </section>

      <section class="rounded-2xl border border-line bg-card p-5">
        <h2 class="text-xl font-semibold">Email verification</h2>
        <p class="mt-3 text-sm text-muted">{{ profile.email_verified ? 'This email address is verified.' : 'This email address is not verified yet.' }}</p>
        <button v-if="!profile.email_verified" type="button" class="mt-4 rounded-full border border-line px-4 py-2 text-sm font-semibold" :disabled="resending" @click="resend">
          {{ resending ? 'Sending…' : 'Resend verification email' }}
        </button>
      </section>

      <section class="rounded-2xl border border-line bg-card p-5">
        <h2 class="text-xl font-semibold">Account and organization</h2>
        <p class="mt-3 text-sm">Account type: {{ accountLabel }}</p>
        <p v-if="organization" class="mt-2 text-sm text-muted">{{ organization.name }} · {{ organization.location || 'Location not set' }}</p>
        <p v-else class="mt-2 text-sm text-muted">This account is not linked to an organization.</p>
        <div class="mt-4 flex flex-wrap gap-3 text-sm">
          <RouterLink v-if="canProvide" to="/media" class="text-ice">Manage showreel</RouterLink>
          <RouterLink v-if="profile.provider_profile" :to="`/talent/${profile.provider_profile.slug}`" class="text-ice">View talent profile</RouterLink>
          <RouterLink v-if="organization?.type === 'vfx_studio'" :to="`/studios/${organization.slug}`" class="text-ice">View studio profile</RouterLink>
        </div>
      </section>

      <p v-if="message" class="text-sm text-ice">{{ message }}</p>
      <p v-if="error" class="text-sm text-red-300">{{ error }}</p>
    </div>
  </Container>
</template>
