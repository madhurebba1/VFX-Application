<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { submitProposal, type ApiProposal } from '@/services/catalog'
import { apiError } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { formatMoney } from '@/utils/format'
import { emailError, required } from '@/utils/validate'

const props = defineProps<{
  open: boolean
  projectSlug: string
  projectTitle: string
  estimatedBudget: string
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
  amount: '',
  rate: '',
  availability: '',
})
const errors = reactive<Record<string, string>>({})

const active = computed(() => props.current && props.current.status !== 'declined' ? props.current : null)
const representsOrganization = computed(() => {
  const type = auth.user?.accountType
  return type === 'team' || type === 'studio' || type === 'production'
})
const submittedAmount = computed(() => {
  const amount = active.value?.estimated_cost
  if (amount == null) return ''
  return formatMoney(amount, active.value?.currency || 'INR')
})
const submittedPreview = computed(() => /^[1-9]\d*$/.test(String(form.amount ?? '').trim())
  ? formatMoney(Number(form.amount), 'INR')
  : '')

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
  errors.amount = /^[1-9]\d*$/.test(String(form.amount ?? '').trim()) ? '' : 'Enter the negotiated amount in whole rupees.'
  errors.rate = ''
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
      amount: Number(String(form.amount).trim()),
      currency: 'INR',
      organizationId: representsOrganization.value ? auth.user?.organizationId : null,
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
        <span v-if="submittedPreview"> The negotiated amount is {{ submittedPreview }}.</span>
      </p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <div v-else-if="active" class="space-y-4">
      <p class="text-sm leading-6 text-muted">{{ projectTitle }}</p>
      <p class="text-sm text-muted">Estimated project budget: {{ estimatedBudget }}</p>
      <p class="text-sm">Status: <span class="font-semibold capitalize">{{ active.status }}</span></p>
      <p class="text-sm font-semibold">{{ submittedAmount || 'No negotiated amount was stored with this proposal.' }}</p>
      <p v-if="active.currency" class="text-sm text-muted">Currency: {{ active.currency }}</p>
      <p class="text-sm leading-6 text-muted">{{ active.letter }}</p>
      <p v-if="active.rate" class="text-sm text-muted">{{ active.rate }}</p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <form v-else class="space-y-4" @submit.prevent="submit">
      <p class="text-sm leading-6 text-muted">{{ projectTitle }}</p>
      <p class="text-sm text-muted">Estimated project budget: {{ estimatedBudget }}. The negotiated amount below is the price you are proposing.</p>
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
      <AppField v-model="form.amount" label="Negotiated amount (INR)" type="number" placeholder="64000" required :error="errors.amount" />
      <p v-if="submittedPreview" class="text-sm text-muted">You are proposing {{ submittedPreview }}. This is separate from the estimated project budget.</p>
      <AppField v-model="form.rate" label="Rate note" placeholder="Optional day rate or staffing note" :error="errors.rate" />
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
