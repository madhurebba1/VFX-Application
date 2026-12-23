<script setup lang="ts">
import { onMounted, ref } from 'vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { fetchPayments, type PaymentRecord } from '@/services/dashboard'

const items = ref<PaymentRecord[]>([])
const loading = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    items.value = await fetchPayments()
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Payments</h1>
    <p class="mt-2 text-sm text-muted">These rows come from the existing payment foundation. Live capture stays disabled until a gateway is configured. No sample transactions are shown.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading payments…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No payment records" text="A payment appears only after a real checkout is recorded by the API." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="rounded-2xl border border-line bg-card p-4">
        <p class="font-semibold">{{ item.reference }}</p>
        <p class="text-sm text-muted">{{ item.status }} · {{ item.currency }} {{ (item.amount_paise / 100).toFixed(2) }} · assignment {{ item.assignment_id }}</p>
      </li>
    </ul>
  </section>
</template>
