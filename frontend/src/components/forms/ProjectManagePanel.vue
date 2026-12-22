<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import {
  completeAssignment,
  fetchMyAssignments,
  fetchProjectProposals,
  reviewDeliverable,
  submitDeliverable,
  submitReview,
  updateProposalStatus,
  type ApiAssignment,
  type ApiProposal,
} from '@/services/catalog'
import { apiError, getOnce } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { formatMoney } from '@/utils/format'

const props = defineProps<{
  projectSlug: string
  projectTitle: string
  ownerId?: number
  organizationId?: number | null
  estimatedBudget: string
}>()

const auth = useAuthStore()
const ui = useUiStore()
const proposals = ref<ApiProposal[]>([])
const assignment = ref<ApiAssignment | null>(null)
const deliverables = ref<Array<{ id: number; title: string; status: string; version: number }>>([])
const notes = ref('')
const reviewBody = ref('')
const rating = ref('5')
const file = ref<File | null>(null)
const busy = ref(false)
const confirming = ref<ApiProposal | null>(null)

const isOwner = computed(() => auth.user?.id === props.ownerId)
const isManager = computed(() => isOwner.value || (
  props.organizationId != null && auth.user?.organizationId === props.organizationId
))
const isAssignee = computed(() => assignment.value?.assignee?.id === auth.user?.id)
const isPayeeManager = computed(() => (
  assignment.value?.payee?.organization_id != null
  && auth.user?.organizationId === assignment.value.payee.organization_id
))

function money(amount: number | null | undefined, currency: string | null | undefined): string {
  if (amount == null) return 'No negotiated amount'
  return formatMoney(amount, currency || '')
}

watch(() => `${props.projectSlug}:${auth.user?.id ?? ''}:${props.ownerId ?? ''}:${props.organizationId ?? ''}`, () => {
  void load()
}, { immediate: true })

async function load(fresh = false) {
  if (!auth.user) return
  try {
    if (isManager.value) proposals.value = await fetchProjectProposals(props.projectSlug, fresh)
  } catch {
    proposals.value = []
  }
  try {
    const mine = await fetchMyAssignments(fresh)
    assignment.value = mine.find((item) => item.project?.slug === props.projectSlug) ?? null
    if (assignment.value && (isManager.value || isAssignee.value || isPayeeManager.value)) {
      const response = await getOnce<{ data: Array<{ id: number; title: string; status: string; version: number }> }>(
        `/api/v1/assignments/${assignment.value.id}/deliverables`,
      )
      deliverables.value = response.data.data
    } else {
      deliverables.value = []
    }
  } catch {
    assignment.value = null
  }
}

function askAccept(proposal: ApiProposal) {
  confirming.value = proposal
}

async function setStatus(id: number, status: 'shortlisted' | 'declined' | 'accepted') {
  if (busy.value) return
  busy.value = true
  try {
    await updateProposalStatus(id, status)
    confirming.value = null
    ui.notify(status === 'accepted' ? 'Proposal accepted. Payment has not been collected.' : 'Proposal updated.')
    await load(true)
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    busy.value = false
  }
}

async function sendDelivery() {
  if (busy.value) return
  if (!assignment.value || !file.value) {
    ui.notify('Choose a delivery file.', 'error')
    return
  }
  busy.value = true
  try {
    await submitDeliverable(assignment.value.id, 'Delivery', notes.value, file.value)
    notes.value = ''
    file.value = null
    ui.notify('Deliverable submitted.')
    await load(true)
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    busy.value = false
  }
}

async function decide(id: number, status: 'accepted' | 'revision_requested') {
  if (busy.value) return
  busy.value = true
  try {
    await reviewDeliverable(id, status, status === 'accepted' ? 'Approved.' : 'Please revise.')
    ui.notify(status === 'accepted' ? 'Deliverable approved.' : 'Revision requested.')
    await load(true)
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    busy.value = false
  }
}

async function finish() {
  if (busy.value || !assignment.value) return
  busy.value = true
  try {
    await completeAssignment(assignment.value.id)
    ui.notify('Assignment completed.')
    await load(true)
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    busy.value = false
  }
}

async function review() {
  if (busy.value || !assignment.value || !auth.user) return
  if (reviewBody.value.trim().length < 10) {
    ui.notify('Write at least a short review.', 'error')
    return
  }
  busy.value = true
  try {
    const subjectUser = isManager.value ? assignment.value.assignee?.id : props.ownerId
    await submitReview({
      assignment_id: assignment.value.id,
      subject_user_id: props.organizationId && !isManager.value ? undefined : subjectUser,
      subject_organization_id: !isManager.value && props.organizationId ? props.organizationId : undefined,
      rating: Number(rating.value),
      body: reviewBody.value,
    })
    ui.notify('Review published.')
    reviewBody.value = ''
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    busy.value = false
  }
}

function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  file.value = input.files?.[0] ?? null
}
</script>

<template>
  <section v-if="auth.user && (isManager || isAssignee || isPayeeManager || assignment)" class="rounded-2xl border border-line bg-card p-5">
    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Workspace</p>

    <div v-if="isManager" class="mt-4 space-y-4">
      <h2 class="text-lg font-semibold">Proposals</h2>
      <p class="text-sm text-muted">Estimated project budget: {{ estimatedBudget }}</p>
      <p v-if="proposals.length === 0" class="text-sm text-muted">No proposals yet.</p>
      <article v-for="proposal in proposals" :key="proposal.id" class="rounded-xl border border-line p-4">
        <p class="text-sm font-semibold">{{ proposal.user?.name }} · {{ proposal.role_title }}</p>
        <p class="mt-1 text-xs uppercase tracking-wide text-muted">{{ proposal.status }}</p>
        <p class="mt-2 text-sm font-semibold">{{ money(proposal.estimated_cost, proposal.currency) }}</p>
        <p v-if="proposal.currency" class="text-xs text-muted">Currency {{ proposal.currency }}</p>
        <p class="mt-2 text-sm leading-6 text-muted">{{ proposal.letter }}</p>
        <div v-if="confirming?.id === proposal.id" class="mt-3 space-y-2 rounded-xl border border-line bg-panel p-3">
          <p class="text-sm font-semibold">Confirm acceptance</p>
          <p class="text-sm text-muted">{{ projectTitle }}</p>
          <p class="text-sm">{{ proposal.user?.name }} · {{ proposal.role_title }}</p>
          <p class="text-sm font-semibold">{{ money(proposal.estimated_cost, proposal.currency) }} · {{ proposal.currency }}</p>
          <p v-if="proposal.availability" class="text-sm text-muted">Availability: {{ proposal.availability }}</p>
          <p class="text-sm leading-6 text-muted">{{ proposal.letter }}</p>
          <p class="text-sm text-muted">Accepting records these commercial terms. It does not collect a payment.</p>
          <div class="flex flex-wrap gap-2">
            <AppButton type="button" size="sm" :disabled="busy" @click="setStatus(proposal.id, 'accepted')">Confirm acceptance</AppButton>
            <AppButton type="button" size="sm" variant="secondary" :disabled="busy" @click="confirming = null">Cancel</AppButton>
          </div>
        </div>
        <div v-else-if="proposal.status === 'submitted' || proposal.status === 'shortlisted'" class="mt-3 flex flex-wrap gap-2">
          <AppButton type="button" size="sm" :disabled="busy" @click="setStatus(proposal.id, 'shortlisted')">Shortlist</AppButton>
          <AppButton type="button" size="sm" :disabled="busy" @click="askAccept(proposal)">Accept</AppButton>
          <AppButton type="button" size="sm" variant="secondary" :disabled="busy" @click="setStatus(proposal.id, 'declined')">Decline</AppButton>
        </div>
      </article>
    </div>

    <div v-if="assignment" class="mt-5 space-y-3">
      <h2 class="text-lg font-semibold">Assignment</h2>
      <p class="text-sm text-muted">Estimated project budget: {{ estimatedBudget }}</p>
      <p class="text-sm font-semibold">Accepted amount: {{ money(assignment.agreed_budget, assignment.currency) }}</p>
      <p v-if="assignment.currency" class="text-sm text-muted">Currency {{ assignment.currency }}. This accepted amount stays fixed if the project budget changes.</p>
      <p class="text-sm text-muted">Status: {{ assignment.status }}</p>
      <ul class="space-y-2 text-sm">
        <li v-for="item in deliverables" :key="item.id" class="flex items-center justify-between gap-3">
          <span>v{{ item.version }} {{ item.title }} · {{ item.status }}</span>
          <span v-if="isManager && item.status === 'submitted'" class="flex gap-2">
            <button type="button" class="font-semibold text-foam" @click="decide(item.id, 'accepted')">Approve</button>
            <button type="button" class="font-semibold text-ice" @click="decide(item.id, 'revision_requested')">Revise</button>
          </span>
        </li>
      </ul>
      <form v-if="isAssignee && assignment.status !== 'completed'" class="space-y-3" @submit.prevent="sendDelivery">
        <AppField v-model="notes" label="Delivery notes" multiline :rows="3" />
        <input type="file" class="block w-full text-sm" @change="onFile" />
        <AppButton type="submit" size="sm" :disabled="busy">Submit deliverable</AppButton>
      </form>
      <AppButton v-if="isManager && assignment.status !== 'completed'" type="button" size="sm" :disabled="busy" @click="finish">
        Complete assignment
      </AppButton>
      <form v-if="assignment.status === 'completed'" class="space-y-3" @submit.prevent="review">
        <AppField v-model="rating" label="Rating" :options="[
          { value: '5', label: '5' },
          { value: '4', label: '4' },
          { value: '3', label: '3' },
          { value: '2', label: '2' },
          { value: '1', label: '1' },
        ]" />
        <AppField v-model="reviewBody" label="Review" multiline :rows="3" />
        <AppButton type="submit" size="sm" :disabled="busy">Publish review</AppButton>
      </form>
    </div>
  </section>
</template>
