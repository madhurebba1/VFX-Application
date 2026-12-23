<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { fetchMyAssignments, reviewDeliverable, submitDeliverable, type ApiAssignment } from '@/services/catalog'
import { downloadDeliverable } from '@/services/dashboard'
import { apiError, http } from '@/services/http'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

interface DeliverableRow {
  id: number
  title: string
  status: string
  version: number
  notes?: string | null
  original_name?: string | null
  review_notes?: string | null
}

const auth = useAuthStore()
const ui = useUiStore()
const assignments = ref<ApiAssignment[]>([])
const selected = ref<number | null>(null)
const deliverables = ref<DeliverableRow[]>([])
const title = ref('')
const notes = ref('')
const file = ref<File | null>(null)
const loading = ref(true)
const error = ref('')

async function loadAssignments() {
  loading.value = true
  error.value = ''
  try {
    assignments.value = await fetchMyAssignments(true)
    if (!selected.value && assignments.value[0]) selected.value = assignments.value[0].id
    if (selected.value) await loadDeliverables()
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function loadDeliverables() {
  if (!selected.value) return
  const response = await http.get<{ data: DeliverableRow[] }>(`/api/v1/assignments/${selected.value}/deliverables`)
  deliverables.value = response.data.data
}

async function upload() {
  if (!selected.value || !file.value) return
  try {
    await submitDeliverable(selected.value, title.value, notes.value, file.value)
    ui.notify('Deliverable submitted.')
    title.value = ''
    notes.value = ''
    file.value = null
    await loadDeliverables()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function review(id: number, status: 'accepted' | 'revision_requested' | 'rejected') {
  try {
    await reviewDeliverable(id, status, status === 'accepted' ? 'Approved.' : 'Please revise this version.')
    ui.notify('Review saved.')
    await loadDeliverables()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

function onFile(event: Event) {
  file.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

onMounted(() => {
  void loadAssignments()
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Deliverables</h1>
    <p class="mt-2 text-sm text-muted">Upload versions through the existing private media path. Review stays limited to the hiring side.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading deliverables…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="assignments.length === 0" class="mt-6" title="No assignments" text="Deliverables appear after an assignment exists." />
    <div v-else class="mt-6 grid gap-4">
      <label class="text-sm text-muted">
        Assignment
        <select v-model.number="selected" class="mt-2 h-11 w-full rounded-xl border border-line bg-card px-3" @change="loadDeliverables">
          <option v-for="item in assignments" :key="item.id" :value="item.id">{{ item.project?.slug || item.id }} · {{ item.status }}</option>
        </select>
      </label>
      <form v-if="auth.canProvide" class="grid gap-3 rounded-2xl border border-line bg-card p-4" @submit.prevent="upload">
        <input v-model="title" class="h-11 rounded-xl border border-line bg-panel px-3" placeholder="Title" required>
        <textarea v-model="notes" class="min-h-24 rounded-xl border border-line bg-panel px-3 py-2" placeholder="Notes" />
        <input type="file" @change="onFile">
        <AppButton type="submit">Submit deliverable</AppButton>
      </form>
      <ul class="grid gap-3">
        <li v-for="item in deliverables" :key="item.id" class="rounded-2xl border border-line bg-panel p-4">
          <p class="font-semibold">{{ item.title }} · v{{ item.version }}</p>
          <p class="text-sm text-muted">{{ item.status }}<span v-if="item.review_notes"> · {{ item.review_notes }}</span></p>
          <div class="mt-3 flex flex-wrap gap-2">
            <AppButton size="sm" variant="secondary" @click="downloadDeliverable(item.id, item.original_name || `${item.title}.bin`)">Download</AppButton>
          </div>
          <div v-if="auth.canHire" class="mt-3 flex flex-wrap gap-2">
            <AppButton size="sm" @click="review(item.id, 'accepted')">Approve</AppButton>
            <AppButton size="sm" variant="secondary" @click="review(item.id, 'revision_requested')">Request revision</AppButton>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
