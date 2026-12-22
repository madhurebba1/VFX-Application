<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { emailError, required } from '@/utils/validate'

const props = defineProps<{
  open: boolean
  recipient: string
}>()

const emit = defineEmits<{
  close: []
}>()

const auth = useAuthStore()
const ui = useUiStore()
const sent = ref(false)
const form = reactive({ name: '', email: '', start: '', message: '' })
const errors = reactive<Record<string, string>>({})

watch(() => props.open, (open) => {
  if (!open) return
  sent.value = false
  form.name = auth.user?.name ?? ''
  form.email = auth.user?.email ?? ''
})

function submit() {
  errors.name = required(form.name, 'Name')
  errors.email = emailError(form.email)
  errors.start = required(form.start, 'Start window')
  errors.message = form.message.trim().length < 20 ? 'Describe the work in at least a sentence.' : ''
  if (Object.values(errors).some(Boolean)) return
  sent.value = true
  ui.notify(`This screen does not send a hire request yet. Use a project proposal to contact ${props.recipient}.`)
}
</script>

<template>
  <AppModal :open="open" :title="sent ? 'Request not sent' : `Contact ${recipient}`" @close="emit('close')">
    <div v-if="sent" class="space-y-4">
      <p class="text-sm leading-6 text-muted">
        This screen does not send a message to {{ recipient }}. Submit a proposal from a project page, or wait for the signed-in inbox.
      </p>
      <AppButton type="button" @click="emit('close')">Close</AppButton>
    </div>
    <form v-else class="space-y-4" @submit.prevent="submit">
      <AppField v-model="form.name" label="Full name" required :error="errors.name" autocomplete="name" />
      <AppField v-model="form.email" label="Email" type="email" required :error="errors.email" autocomplete="email" />
      <AppField v-model="form.start" label="Start window" placeholder="February 2027" required :error="errors.start" />
      <AppField v-model="form.message" label="Work to discuss" multiline required :error="errors.message" placeholder="Sequence, department, and rough schedule." />
      <AppButton type="submit">Continue</AppButton>
    </form>
  </AppModal>
</template>
