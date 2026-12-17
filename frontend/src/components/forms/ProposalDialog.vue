<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { submitProposal, type ApiProposal } from '@/services/catalog'
import { apiError } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { emailError, required } from '@/utils/validate'

const props = defineProps<{
  open: boolean
  projectSlug: string
  projectTitle: string
  current: ApiProposal | null
}>()

const emit = defineEmits<{
  close: []
  submitted: [proposal: ApiProposal]
}>()

const auth = useAuthStore()
const ui = useUiStore()
const sent = ref(false)
const submitting = ref(false)
const resending = ref(false)
const form = reactive({
  name: '',
  email: '',
  role: '',
  letter: '',
  rate: '',
  availability: '',
})
const errors = reactive<Record<string, string>>({})

const active = computed(() => props.current && props.current.status !== 'declined' ? props.current : null)

watch(() => props.open, (open) => {
  if (!open) return
  sent.value = false
  form.name = auth.user?.name ?? ''
  form.email = auth.user?.email ?? ''
  form.role = auth.user?.title ?? ''
})

function validate() {
  errors.name = required(form.name, 'Name')
  errors.email = emailError(form.email)
  errors.role = required(form.role, 'Role')
  errors.letter = form.letter.trim().length < 40 ? 'Add at least a short note about the shots you would take (40 characters).' : ''
  errors.rate = required(form.rate, 'Rate')
  errors.availability = form.availability === 'available' || form.availability === 'limited' || form.availability === 'booked'
    ? ''
    : 'Choose your availability.'
  return Object.values(errors).every((value) => !value)
}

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

async function submit() {
  if (submitting.value || active.value) return
  if (!auth.user?.emailVerified) {
    ui.notify('Verify your email before sending a proposal.', 'error')
    return
  }
  if (!validate()) return
  submitting.value = true
  try {
    const created = await submitProposal({
      projectSlug: props.projectSlug,
      name: form.name.trim(),
      email: form.email.trim(),
      role: form.role.trim(),
      letter: form.letter.trim(),
      rate: form.rate.trim(),
      availability: form.availability.trim(),
      submittedAt: new Date().toISOString(),
    })
    sent.value = true
    emit('submitted', created)
    ui.notify('Proposal submitted.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AppModal :open="open" :title="sent ? 'Proposal received' : active ? 'Your proposal' : 'Submit a proposal'" @close="emit('close')">
    <div v-if="sent" class="space-y-4">
      <p class="text-sm leading-6 text-muted">
        Your proposal for <span class="text-foam">{{ projectTitle }}</span> has been sent to the organization.
      </p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <div v-else-if="active" class="space-y-4">
      <p class="text-sm leading-6 text-muted">{{ projectTitle }}</p>
      <p class="text-sm">Status: <span class="font-semibold capitalize">{{ active.status }}</span></p>
      <p class="text-sm leading-6 text-muted">{{ active.letter }}</p>
      <p v-if="active.rate" class="text-sm text-muted">{{ active.rate }}</p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <form v-else class="space-y-4" @submit.prevent="submit">
      <p class="text-sm leading-6 text-muted">{{ projectTitle }}</p>
      <p v-if="!auth.isSignedIn" class="text-sm text-muted">
        <RouterLink to="/login" class="font-semibold text-foam">Sign in</RouterLink>
        with a provider account before sending this proposal.
      </p>
      <p v-else-if="!auth.user?.emailVerified" class="text-sm leading-6 text-muted">
        Verify your email before sending a proposal.
        <button type="button" class="font-semibold text-foam" :disabled="resending" @click="resend">
          {{ resending ? 'Sending…' : 'Resend verification email' }}
        </button>
      </p>
      <AppField v-model="form.name" label="Full name" required :error="errors.name" autocomplete="name" />
      <AppField v-model="form.email" label="Email" type="email" required :error="errors.email" autocomplete="email" />
      <AppField v-model="form.role" label="Role on this project" placeholder="Senior compositor" required :error="errors.role" />
      <AppField v-model="form.letter" label="Approach" multiline :rows="5" required :error="errors.letter" placeholder="Which shots you would take, the software you would use, and how you would staff the package." />
      <AppField v-model="form.rate" label="Rate or bid" placeholder="$90 / hour or a fixed bid" required :error="errors.rate" />
      <AppField
        v-model="form.availability"
        label="Availability"
        :options="[
          { value: 'available', label: 'Available' },
          { value: 'limited', label: 'Limited availability' },
          { value: 'booked', label: 'Booked' },
        ]"
        placeholder="Select availability"
        required
        :error="errors.availability"
      />
      <AppButton type="submit" :disabled="submitting || !auth.user?.emailVerified">{{ submitting ? 'Sending…' : 'Submit proposal' }}</AppButton>
    </form>
  </AppModal>
</template>
