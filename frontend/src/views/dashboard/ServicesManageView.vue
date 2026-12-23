<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { deleteListing, fetchCatalogServices, fetchMyListings, saveListing, type ProviderListing } from '@/services/dashboard'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
const listings = ref<ProviderListing[]>([])
const catalog = ref<Array<{ id: number; name: string }>>([])
const loading = ref(true)
const error = ref('')
const saving = ref(false)
const editingId = ref<number | null>(null)
const form = reactive({
  service_id: '',
  title: '',
  summary: '',
  availability: 'available',
  price_min: '',
  price_max: '',
  is_published: 'yes',
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [mine, services] = await Promise.all([fetchMyListings(), fetchCatalogServices()])
    listings.value = mine
    catalog.value = services
    if (!form.service_id && services[0]) form.service_id = String(services[0].id)
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

function edit(item: ProviderListing) {
  editingId.value = item.id
  form.service_id = String(item.service_id)
  form.title = item.title ?? ''
  form.summary = item.summary ?? ''
  form.availability = item.availability ?? 'available'
  form.price_min = item.price_min ? String(item.price_min) : ''
  form.price_max = item.price_max ? String(item.price_max) : ''
  form.is_published = item.is_published ? 'yes' : 'no'
}

async function submit() {
  if (saving.value) return
  saving.value = true
  try {
    await saveListing({
      service_id: Number(form.service_id),
      title: form.title,
      summary: form.summary,
      availability: form.availability,
      price_min: form.price_min ? Number(form.price_min) : null,
      price_max: form.price_max ? Number(form.price_max) : null,
      currency: 'INR',
      is_published: form.is_published === 'yes',
    }, editingId.value ?? undefined)
    ui.notify('Service listing saved.')
    editingId.value = null
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    saving.value = false
  }
}

async function remove(id: number) {
  if (!window.confirm('Delete this service listing?')) return
  try {
    await deleteListing(id)
    ui.notify('Service listing deleted.')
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
    <h1 class="text-3xl font-semibold tracking-tight">Services</h1>
    <p class="mt-2 text-sm text-muted">Publish the VFX services you offer. Amounts are whole rupees.</p>
    <form class="mt-6 grid gap-4 rounded-2xl border border-line bg-card p-5 md:grid-cols-2" @submit.prevent="submit">
      <AppField v-model="form.service_id" label="Catalog service" :options="catalog.map((item) => ({ value: String(item.id), label: item.name }))" />
      <AppField v-model="form.title" label="Listing title" />
      <AppField v-model="form.availability" label="Availability" :options="[{ value: 'available', label: 'Available' }, { value: 'limited', label: 'Limited' }, { value: 'booked', label: 'Booked' }]" />
      <AppField v-model="form.is_published" label="Publication" :options="[{ value: 'yes', label: 'Published' }, { value: 'no', label: 'Hidden' }]" />
      <AppField v-model="form.price_min" label="Minimum INR" />
      <AppField v-model="form.price_max" label="Maximum INR" />
      <div class="md:col-span-2">
        <AppField v-model="form.summary" label="Description" multiline />
      </div>
      <AppButton type="submit" :disabled="saving">{{ saving ? 'Saving…' : editingId ? 'Update service' : 'Add service' }}</AppButton>
    </form>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading services…</p>
    <p v-else-if="error" class="mt-6 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="listings.length === 0" class="mt-6" title="No service listings" text="Add a service to appear in provider discovery." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in listings" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-panel p-4">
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
