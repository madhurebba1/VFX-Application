<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError, http } from '@/services/http'
import { updateProposalStatus, type ApiProposal } from '@/services/catalog'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const items = ref<ApiProposal[]>([])
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await http.get<{ data: ApiProposal[] }>('/api/v1/proposals', { params: { per_page: 50 } })
    items.value = response.data.data
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function setStatus(id: number, status: 'shortlisted' | 'declined' | 'accepted' | 'withdrawn') {
  try {
    if (status === 'withdrawn') {
      await http.patch(`/api/v1/proposals/${id}/status`, { status })
    } else {
      await updateProposalStatus(id, status)
    }
    ui.notify('Proposal updated.')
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
    <h1 class="text-3xl font-semibold tracking-tight">Proposals</h1>
    <p class="mt-2 text-sm text-muted">Review submitted work, withdraw your own proposal, or accept a provider through the assignment workflow.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading proposals…</p>
    <p v-else-if="error" class="mt-6 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No proposals" text="Proposals appear here after a provider applies to a published project." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="rounded-2xl border border-line bg-card p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="font-semibold">{{ item.role_title }}</p>
            <p class="text-sm text-muted">{{ item.project?.title || item.project?.slug }} · {{ item.status }} · {{ item.user?.name }}</p>
            <p class="mt-1 text-sm text-muted">{{ item.currency || 'INR' }} {{ item.estimated_cost ?? '—' }} · {{ item.estimated_days ?? '—' }} days · {{ item.availability || 'availability not set' }}</p>
            <p class="mt-2 text-sm leading-6 text-muted">{{ item.letter }}</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <AppButton v-if="item.project?.slug" size="sm" variant="secondary" :to="`/projects/${item.project.slug}`">Open project</AppButton>
            <AppButton v-if="item.user?.id === auth.user?.id && (item.status === 'submitted' || item.status === 'shortlisted')" size="sm" variant="ghost" @click="setStatus(item.id, 'withdrawn')">Withdraw</AppButton>
            <template v-if="auth.canHire && item.user?.id !== auth.user?.id && (item.status === 'submitted' || item.status === 'shortlisted')">
              <AppButton size="sm" variant="secondary" @click="setStatus(item.id, 'shortlisted')">Shortlist</AppButton>
              <AppButton size="sm" variant="secondary" @click="setStatus(item.id, 'declined')">Reject</AppButton>
              <AppButton size="sm" @click="setStatus(item.id, 'accepted')">Accept</AppButton>
            </template>
          </div>
        </div>
      </li>
    </ul>
  </section>
</template>
