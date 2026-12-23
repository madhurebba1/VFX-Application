<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { fetchMyAssignments, completeAssignment, submitReview, type ApiAssignment } from '@/services/catalog'
import { openConversation } from '@/services/dashboard'
import { apiError } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const items = ref<ApiAssignment[]>([])
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    items.value = await fetchMyAssignments(true)
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function message(item: ApiAssignment) {
  const otherId = auth.canHire ? item.payee?.user_id : item.payer?.user_id
  if (!otherId) {
    ui.notify('The other party is not available for messaging.', 'error')
    return
  }
  try {
    await openConversation([otherId], item.project?.title || `Assignment ${item.id}`, item.project_id)
    ui.notify('Conversation opened.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function review(item: ApiAssignment) {
  const subjectUserId = auth.canHire ? item.payee?.user_id ?? item.assignee?.id : item.payer?.user_id
  if (!subjectUserId) return
  try {
    await submitReview({
      assignment_id: item.id,
      subject_user_id: subjectUserId,
      rating: 5,
      body: 'Completed assignment review.',
    })
    ui.notify('Review submitted.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function complete(id: number) {
  if (!window.confirm('Mark this assignment completed?')) return
  try {
    await completeAssignment(id)
    ui.notify('Assignment completed.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Assignments</h1>
    <p class="mt-2 text-sm text-muted">Active work uses the accepted proposal snapshot. Payment capture stays disabled until a live gateway is configured.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading assignments…</p>
    <p v-else-if="error" class="mt-6 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No assignments" text="An assignment appears after a proposal is accepted." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="rounded-2xl border border-line bg-card p-4">
        <p class="font-semibold">{{ item.project?.slug || `Assignment ${item.id}` }}</p>
        <p class="text-sm text-muted">{{ item.status }} · {{ item.currency }} {{ item.agreed_budget ?? '—' }} · {{ item.terms?.role_title }} · deadline {{ item.deadline || 'not set' }}</p>
        <div class="mt-3 flex flex-wrap gap-2">
          <AppButton v-if="item.project?.slug" size="sm" variant="secondary" :to="`/projects/${item.project.slug}`">Open workspace</AppButton>
          <AppButton size="sm" variant="secondary" to="/dashboard/deliverables">Deliverables</AppButton>
          <AppButton size="sm" variant="secondary" to="/dashboard/payments">Payment status</AppButton>
          <AppButton size="sm" variant="secondary" @click="message(item)">Message</AppButton>
          <AppButton v-if="auth.canHire && item.status !== 'completed'" size="sm" @click="complete(item.id)">Complete</AppButton>
          <AppButton v-if="item.status === 'completed'" size="sm" variant="ghost" @click="review(item)">Submit review</AppButton>
        </div>
      </li>
    </ul>
  </section>
</template>
