<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import { fetchCategories } from '@/services/dashboard'
import { apiError, http } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

interface MeResponse {
  id: number
  name: string
  account_type: string
  title?: string | null
  location?: string | null
  avatar_url?: string | null
  provider_profile?: {
    slug: string
    title: string
    bio?: string | null
    location?: string | null
    availability?: string | null
    category_id?: number | null
    skills?: string[]
    software?: string[]
    years_experience?: number | null
  } | null
  organizations?: Array<{
    id: number
    name: string
    slug: string
    type?: string
    location?: string | null
    website?: string | null
    about?: string | null
    logo_url?: string | null
    cover_url?: string | null
    studio_profile?: {
      headline?: string | null
      about?: string | null
      location?: string | null
      specializations?: string[]
      team_size?: number | null
    } | null
  }>
}

const auth = useAuthStore()
const ui = useUiStore()
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const profile = ref<MeResponse | null>(null)
const categories = ref<Array<{ id: number; name: string }>>([])

const form = reactive({
  name: '',
  title: '',
  location: '',
  bio: '',
  availability: 'available',
  category_id: '',
  skills: '',
  software: '',
  years_experience: '',
  organization_name: '',
  organization_location: '',
  organization_website: '',
  organization_about: '',
  headline: '',
  specializations: '',
  team_size: '',
})

const organization = computed(() => profile.value?.organizations?.[0] ?? null)
const canProvide = computed(() => ['freelancer', 'independent_team', 'vfx_studio'].includes(profile.value?.account_type ?? ''))
const isStudio = computed(() => profile.value?.account_type === 'vfx_studio')

function split(value: string): string[] {
  return value.split(',').map((item) => item.trim()).filter(Boolean)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [me, cats] = await Promise.all([
      http.get<{ data: MeResponse }>('/api/v1/users/me'),
      fetchCategories(),
    ])
    profile.value = me.data.data
    categories.value = cats
    form.name = profile.value.name
    form.title = profile.value.title ?? profile.value.provider_profile?.title ?? ''
    form.location = profile.value.location ?? profile.value.provider_profile?.location ?? ''
    form.bio = profile.value.provider_profile?.bio ?? ''
    form.availability = profile.value.provider_profile?.availability ?? 'available'
    form.category_id = profile.value.provider_profile?.category_id ? String(profile.value.provider_profile.category_id) : ''
    form.skills = (profile.value.provider_profile?.skills ?? []).join(', ')
    form.software = (profile.value.provider_profile?.software ?? []).join(', ')
    form.years_experience = profile.value.provider_profile?.years_experience ? String(profile.value.provider_profile.years_experience) : ''
    form.organization_name = organization.value?.name ?? ''
    form.organization_location = organization.value?.location ?? ''
    form.organization_website = organization.value?.website ?? ''
    form.organization_about = organization.value?.about ?? organization.value?.studio_profile?.about ?? ''
    form.headline = organization.value?.studio_profile?.headline ?? ''
    form.specializations = (organization.value?.studio_profile?.specializations ?? []).join(', ')
    form.team_size = organization.value?.studio_profile?.team_size ? String(organization.value.studio_profile.team_size) : ''
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function save() {
  if (saving.value) return
  saving.value = true
  error.value = ''
  try {
    await http.put('/api/v1/users/me', {
      name: form.name.trim(),
      title: form.title.trim(),
      location: form.location.trim(),
    })
    if (canProvide.value) {
      await http.put('/api/v1/provider-profile', {
        title: form.title.trim() || form.name.trim(),
        location: form.location.trim(),
        bio: form.bio.trim(),
        availability: form.availability,
        category_id: form.category_id ? Number(form.category_id) : null,
        skills: split(form.skills),
        software: split(form.software),
        years_experience: form.years_experience ? Number(form.years_experience) : null,
      })
    }
    if (organization.value) {
      await http.put(`/api/v1/organizations/${organization.value.id}`, {
        name: form.organization_name.trim(),
        location: form.organization_location.trim(),
        website: form.organization_website.trim() || null,
        about: form.organization_about.trim(),
      })
      if (isStudio.value) {
        await http.put(`/api/v1/studios/${organization.value.id}`, {
          headline: form.headline.trim(),
          about: form.organization_about.trim(),
          location: form.organization_location.trim(),
          specializations: split(form.specializations),
          team_size: form.team_size ? Number(form.team_size) : null,
        })
      }
    }
    await auth.refresh()
    await load()
    ui.notify('Profile saved.')
  } catch (cause) {
    error.value = apiError(cause)
    ui.notify(error.value, 'error')
  } finally {
    saving.value = false
  }
}

async function upload(event: Event, category: string) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  try {
    const body = new FormData()
    body.append('file', file)
    body.append('category', category)
    await http.post('/api/v1/media', body)
    ui.notify('Image submitted for review.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    input.value = ''
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Profile</h1>
    <p class="mt-2 text-sm text-muted">Update the public details for this account. Image publication still follows media review.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading profile…</p>
    <p v-else-if="error && !profile" class="mt-6 text-sm text-muted">{{ error }}</p>
    <form v-else-if="profile" class="mt-6 grid gap-6" @submit.prevent="save">
      <section class="rounded-2xl border border-line bg-card p-5">
        <div class="flex items-center gap-4">
          <MediaFrame :src="profile.avatar_url || organization?.logo_url || ''" :alt="profile.name" class="size-20 rounded-2xl" />
          <label class="text-sm">
            Profile or logo image
            <input type="file" accept="image/jpeg,image/png,image/webp" class="mt-2 block text-sm" @change="upload($event, isStudio ? 'studio_logo' : 'profile_image')">
          </label>
          <label v-if="organization" class="text-sm">
            Cover image
            <input type="file" accept="image/jpeg,image/png,image/webp" class="mt-2 block text-sm" @change="upload($event, 'cover_image')">
          </label>
        </div>
        <div class="mt-5 grid gap-4 md:grid-cols-2">
          <AppField v-model="form.name" label="Account name" required />
          <AppField v-model="form.title" label="Professional title" />
          <AppField v-model="form.location" label="Location" />
          <AppField v-if="canProvide" v-model="form.availability" label="Availability" :options="[{ value: 'available', label: 'Available' }, { value: 'limited', label: 'Limited' }, { value: 'booked', label: 'Booked' }]" />
          <AppField v-if="canProvide" v-model="form.category_id" label="Primary VFX category" :options="[{ value: '', label: 'No category' }, ...categories.map((item) => ({ value: String(item.id), label: item.name }))]" />
          <AppField v-if="canProvide" v-model="form.years_experience" label="Years of experience" />
          <div v-if="canProvide" class="md:col-span-2">
            <AppField v-model="form.skills" label="Skills" hint="Comma-separated VFX skills" />
          </div>
          <div v-if="canProvide" class="md:col-span-2">
            <AppField v-model="form.software" label="Software" hint="Comma-separated tools" />
          </div>
          <div v-if="canProvide" class="md:col-span-2">
            <AppField v-model="form.bio" label="Biography" multiline />
          </div>
        </div>
      </section>

      <section v-if="organization" class="rounded-2xl border border-line bg-card p-5">
        <h2 class="text-xl font-semibold">Organization profile</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <AppField v-model="form.organization_name" label="Organization name" />
          <AppField v-model="form.organization_location" label="Organization location" />
          <AppField v-model="form.organization_website" label="Website" />
          <AppField v-if="isStudio" v-model="form.headline" label="Studio headline" />
          <AppField v-if="isStudio" v-model="form.team_size" label="Team size" />
          <div class="md:col-span-2">
            <AppField v-model="form.organization_about" label="Description" multiline />
          </div>
          <div v-if="isStudio" class="md:col-span-2">
            <AppField v-model="form.specializations" label="Specializations" hint="Comma-separated VFX specializations" />
          </div>
        </div>
      </section>

      <AppButton type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save profile' }}</AppButton>
      <p v-if="error" class="text-sm text-muted">{{ error }}</p>
    </form>
  </section>
</template>
