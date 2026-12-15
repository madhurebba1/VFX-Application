<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { categories } from '@/data/categories'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { AccountType, Capability } from '@/types'
import { emailError, passwordError, required } from '@/utils/validate'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()

const typeQuery = route.query.type
const accountType = ref<AccountType | ''>(
  typeQuery === 'freelancer' || typeQuery === 'team' || typeQuery === 'studio' || typeQuery === 'production' ? typeQuery : '',
)
const hire = ref(route.query.capability === 'hire')
const provide = ref(route.query.capability === 'provide' || typeQuery === 'freelancer')
const remember = ref(true)

const form = reactive({
  name: '',
  email: '',
  password: '',
  confirm: '',
  organization: '',
  title: '',
  location: '',
  discipline: '',
  teamSize: '',
  website: '',
})
const errors = reactive<Record<string, string>>({})

const types: Array<{ id: AccountType; title: string; text: string }> = [
  { id: 'freelancer', title: 'Freelancer', text: 'An individual VFX artist.' },
  { id: 'team', title: 'Independent Team', text: 'A crew that bids together.' },
  { id: 'studio', title: 'VFX Studio', text: 'A facility. You can hire and provide services.' },
  { id: 'production', title: 'Production Company', text: 'An organization hiring VFX professionals.' },
]

const disciplineOptions = categories.map((item) => ({ value: item.name, label: item.name }))

watch(accountType, (type) => {
  if (type === 'freelancer' || type === 'team') {
    provide.value = true
    hire.value = false
  } else if (type === 'production') {
    hire.value = true
    provide.value = false
  } else if (type === 'studio') {
    hire.value = true
    provide.value = true
  }
})

function submit() {
  errors.accountType = accountType.value ? '' : 'Choose an account type.'
  errors.capabilities = hire.value || provide.value ? '' : 'Select at least one capability.'
  if (!accountType.value) return
  errors.name = required(form.name, accountType.value === 'freelancer' ? 'Full name' : 'Your name')
  errors.email = emailError(form.email)
  errors.password = passwordError(form.password)
  errors.confirm = form.confirm === form.password ? '' : 'Passwords do not match.'
  errors.organization = accountType.value === 'freelancer' ? '' : required(form.organization, 'Organization name')
  errors.title = required(form.title, 'Professional title')
  errors.location = required(form.location, 'Location')
  errors.discipline = accountType.value === 'production' ? '' : required(form.discipline, 'Primary discipline')
  errors.teamSize = accountType.value === 'team' || accountType.value === 'studio' ? required(form.teamSize, 'Team size') : ''
  if (Object.values(errors).some(Boolean)) return

  const capabilities: Capability[] = []
  if (hire.value) capabilities.push('hire')
  if (provide.value) capabilities.push('provide')

  auth.register({
    name: form.name.trim(),
    email: form.email.trim().toLowerCase(),
    accountType: accountType.value as AccountType,
    capabilities,
    organization: (form.organization || form.name).trim(),
    title: form.title.trim(),
  }, remember.value)

  ui.notify('Preview account created on this browser.')
  void router.push(capabilities.includes('hire') && !capabilities.includes('provide') ? '/post-project' : '/talent')
}
</script>

<template>
  <section class="px-4 py-12 md:py-16">
    <div class="mx-auto max-w-3xl">
      <h1 class="text-3xl font-semibold tracking-tight md:text-4xl">Join RebbaStudio</h1>
      <p class="mt-3 max-w-2xl text-sm leading-6 text-muted">
        Create a preview account. Choose who you are, then whether you want to hire, provide VFX services, or both. A studio can select both. Nothing is sent to a server.
      </p>

      <form class="mt-8 space-y-8" @submit.prevent="submit">
        <fieldset>
          <legend class="text-sm font-semibold">Account type</legend>
          <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <button
              v-for="type in types"
              :key="type.id"
              type="button"
              class="rounded-2xl border p-4 text-left transition"
              :class="accountType === type.id ? 'border-brand bg-card' : 'border-line hover:border-zinc-500'"
              :aria-pressed="accountType === type.id"
              @click="accountType = type.id"
            >
              <span class="block font-semibold">{{ type.title }}</span>
              <span class="mt-1 block text-sm text-muted">{{ type.text }}</span>
            </button>
          </div>
          <p v-if="errors.accountType" class="mt-2 text-sm text-red-300">{{ errors.accountType }}</p>
        </fieldset>

        <fieldset>
          <legend class="text-sm font-semibold">What do you want to do?</legend>
          <div class="mt-3 space-y-3">
            <label class="flex items-start gap-3 rounded-2xl border border-line px-4 py-3 text-sm">
              <input v-model="hire" type="checkbox" class="mt-0.5 size-4 accent-violet-500" />
              <span>I want to hire VFX professionals.</span>
            </label>
            <label class="flex items-start gap-3 rounded-2xl border border-line px-4 py-3 text-sm">
              <input v-model="provide" type="checkbox" class="mt-0.5 size-4 accent-violet-500" />
              <span>I want to provide VFX services.</span>
            </label>
          </div>
          <p class="mt-2 text-sm text-muted">Studios and teams often do both. Select the capabilities this account should have.</p>
          <p v-if="errors.capabilities" class="mt-2 text-sm text-red-300">{{ errors.capabilities }}</p>
        </fieldset>

        <div v-if="accountType" class="grid gap-5 rounded-2xl border border-line bg-card p-5 md:p-6">
          <h2 class="text-lg font-semibold">
            {{ accountType === 'freelancer' ? 'Freelancer details' : accountType === 'team' ? 'Team details' : accountType === 'studio' ? 'Studio details' : 'Production details' }}
          </h2>
          <AppField v-model="form.name" :label="accountType === 'freelancer' ? 'Full name' : 'Your name'" required :error="errors.name" autocomplete="name" />
          <AppField
            v-if="accountType !== 'freelancer'"
            v-model="form.organization"
            :label="accountType === 'team' ? 'Team name' : accountType === 'studio' ? 'Studio name' : 'Company name'"
            required
            :error="errors.organization"
          />
          <AppField v-model="form.title" label="Professional title" placeholder="VFX Producer" required :error="errors.title" />
          <AppField v-model="form.location" label="Location" placeholder="Vancouver, Canada" required :error="errors.location" />
          <AppField
            v-if="accountType !== 'production'"
            v-model="form.discipline"
            label="Primary discipline"
            :options="disciplineOptions"
            placeholder="Select a discipline"
            required
            :error="errors.discipline"
          />
          <AppField
            v-if="accountType === 'team' || accountType === 'studio'"
            v-model="form.teamSize"
            label="Team size"
            placeholder="12"
            required
            :error="errors.teamSize"
          />
          <AppField v-if="accountType === 'production'" v-model="form.website" label="Website" placeholder="https://" hint="Optional." />
          <AppField v-model="form.email" label="Email" type="email" required :error="errors.email" autocomplete="email" />
          <AppField v-model="form.password" label="Password" type="password" required :error="errors.password" autocomplete="new-password" hint="At least 8 characters. Not stored in this preview." />
          <AppField v-model="form.confirm" label="Confirm password" type="password" required :error="errors.confirm" autocomplete="new-password" />
          <label class="inline-flex items-center gap-2 text-sm">
            <input v-model="remember" type="checkbox" class="size-4 accent-violet-500" />
            Remember me on this browser
          </label>
        </div>

        <AppButton type="submit">Create account</AppButton>
        <p class="text-sm text-muted">
          Already registered?
          <RouterLink to="/login" class="font-semibold text-foam hover:text-ice">Login</RouterLink>
        </p>
      </form>
    </div>
  </section>
</template>
