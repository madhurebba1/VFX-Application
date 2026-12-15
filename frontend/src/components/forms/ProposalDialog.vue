<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { submitProposal } from '@/services/catalog'
import { useAuthStore } from '@/stores/auth'
import { useMarketplaceStore } from '@/stores/marketplace'
import { useUiStore } from '@/stores/ui'
import { emailError, required } from '@/utils/validate'

const props = defineProps<{
  open: boolean
  projectSlug: string
  projectTitle: string
}>()

const emit = defineEmits<{
  close: []
}>()

const auth = useAuthStore()
const market = useMarketplaceStore()
const ui = useUiStore()
const sent = ref(false)
const submitting = ref(false)
const form = reactive({
  name: '',
  email: '',
  role: '',
  letter: '',
  rate: '',
  availability: '',
})
const errors = reactive<Record<string, string>>({})

watch(() => props.open, (open) => {
  if (!open) return
  sent.value = Boolean(market.proposalFor(props.projectSlug))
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
  errors.availability = required(form.availability, 'Availability')
  return Object.values(errors).every((value) => !value)
}

async function submit() {
  if (!validate()) return
  submitting.value = true
  try {
    await submitProposal({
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
    ui.notify('Proposal stored in this preview.')
  } catch (cause) {
    ui.notify(cause instanceof Error ? cause.message : 'Proposal could not be sent.', 'error')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AppModal :open="open" :title="sent ? 'Proposal received' : 'Submit a proposal'" @close="emit('close')">
    <div v-if="sent" class="space-y-4">
      <p class="text-sm leading-6 text-muted">
        Your proposal for <span class="text-foam">{{ projectTitle }}</span> is saved in this browser. A connected API will deliver it to the production.
      </p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <form v-else class="space-y-4" @submit.prevent="submit">
      <p class="text-sm leading-6 text-muted">{{ projectTitle }}</p>
      <AppField v-model="form.name" label="Full name" required :error="errors.name" autocomplete="name" />
      <AppField v-model="form.email" label="Email" type="email" required :error="errors.email" autocomplete="email" />
      <AppField v-model="form.role" label="Role on this project" placeholder="Senior compositor" required :error="errors.role" />
      <AppField v-model="form.letter" label="Approach" multiline :rows="5" required :error="errors.letter" placeholder="Which shots you would take, the software you would use, and how you would staff the package." />
      <AppField v-model="form.rate" label="Rate or bid" placeholder="$90 / hour or a fixed bid" required :error="errors.rate" />
      <AppField v-model="form.availability" label="Availability" placeholder="From 12 January, 30 hours a week" required :error="errors.availability" />
      <AppButton type="submit" :disabled="submitting">{{ submitting ? 'Sending…' : 'Submit proposal' }}</AppButton>
    </form>
  </AppModal>
</template>
