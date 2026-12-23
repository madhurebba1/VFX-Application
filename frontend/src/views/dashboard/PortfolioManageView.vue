<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError, http } from '@/services/http'
import { deletePortfolio, fetchCategories, fetchMyPortfolios, savePortfolio, type PortfolioRecord } from '@/services/dashboard'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const items = ref<PortfolioRecord[]>([])
const categories = ref<Array<{ id: number; name: string }>>([])
const loading = ref(true)
const error = ref('')
const editingId = ref<number | null>(null)
const form = reactive({ title: '', summary: '', category_id: '', is_published: 'yes' })

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [portfolios, cats] = await Promise.all([fetchMyPortfolios(), fetchCategories()])
    items.value = portfolios
    categories.value = cats
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

function edit(item: PortfolioRecord) {
  editingId.value = item.id
  form.title = item.title
  form.summary = item.summary ?? ''
  form.category_id = item.category_id ? String(item.category_id) : ''
  form.is_published = item.is_published ? 'yes' : 'no'
}

async function submit() {
  try {
    await savePortfolio({
      title: form.title,
      summary: form.summary,
      category_id: form.category_id ? Number(form.category_id) : null,
      organization_id: auth.user?.accountType === 'freelancer' ? null : auth.user?.organizationId,
      is_published: form.is_published === 'yes',
    }, editingId.value ?? undefined)
    ui.notify('Portfolio saved.')
    editingId.value = null
    form.title = ''
    form.summary = ''
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function uploadImage(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  try {
    const body = new FormData()
    body.append('file', file)
    body.append('category', 'portfolio_image')
    await http.post('/api/v1/media', body)
    ui.notify('Portfolio image submitted for review.')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    input.value = ''
  }
}

async function remove(id: number) {
  if (!window.confirm('Delete this portfolio item?')) return
  try {
    await deletePortfolio(id)
    ui.notify('Portfolio deleted.')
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
    <h1 class="text-3xl font-semibold tracking-tight">Portfolio</h1>
    <p class="mt-2 text-sm text-muted">Add portfolio records for proposals. Unpublished items stay private.</p>
    <form class="mt-6 grid gap-4 rounded-2xl border border-line bg-card p-5" @submit.prevent="submit">
      <AppField v-model="form.title" label="Title" required />
      <AppField v-model="form.category_id" label="VFX category" :options="[{ value: '', label: 'No category' }, ...categories.map((item) => ({ value: String(item.id), label: item.name }))]" />
      <AppField v-model="form.is_published" label="Publication" :options="[{ value: 'yes', label: 'Published' }, { value: 'no', label: 'Hidden' }]" />
      <AppField v-model="form.summary" label="Description" multiline />
      <label class="text-sm text-muted">
        Portfolio image
        <input type="file" accept="image/jpeg,image/png,image/webp" class="mt-2 block text-sm" @change="uploadImage">
      </label>
      <AppButton type="submit">{{ editingId ? 'Update item' : 'Add item' }}</AppButton>
    </form>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading portfolio…</p>
    <p v-else-if="error" class="mt-6 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No portfolio items" text="Add a portfolio item before attaching work to a proposal." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-panel p-4">
        <div>
          <p class="font-semibold">{{ item.title }}</p>
          <p class="text-sm text-muted">{{ item.summary || 'No description' }} · {{ item.is_published ? 'Published' : 'Hidden' }}</p>
        </div>
        <div class="flex gap-2">
          <AppButton size="sm" variant="secondary" @click="edit(item)">Edit</AppButton>
          <AppButton size="sm" variant="ghost" @click="remove(item.id)">Delete</AppButton>
        </div>
      </li>
    </ul>
  </section>
</template>
