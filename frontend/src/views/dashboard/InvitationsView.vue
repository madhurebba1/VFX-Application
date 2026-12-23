<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import {
  acceptInvitation,
  declineInvitation,
  fetchMyInvitations,
  fetchOrgInvitations,
  inviteMember,
  revokeInvitation,
  type InvitationRecord,
} from '@/services/dashboard'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const mine = ref<InvitationRecord[]>([])
const sent = ref<InvitationRecord[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive({ email: '', role: 'member' })

async function load() {
  loading.value = true
  error.value = ''
  try {
    mine.value = await fetchMyInvitations()
    if (auth.user?.organizationId) sent.value = await fetchOrgInvitations(auth.user.organizationId)
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function invite() {
  if (!auth.user?.organizationId) return
  try {
    await inviteMember(auth.user.organizationId, form.email, form.role)
    ui.notify('Invitation sent.')
    form.email = ''
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function accept(token?: string) {
  if (!token) return
  try {
    await acceptInvitation(token)
    ui.notify('Invitation accepted.')
    await auth.refresh()
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function decline(token?: string) {
  if (!token) return
  try {
    await declineInvitation(token)
    ui.notify('Invitation declined.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function revoke(id: number) {
  if (!auth.user?.organizationId) return
  try {
    await revokeInvitation(auth.user.organizationId, id)
    ui.notify('Invitation revoked.')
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
    <h1 class="text-3xl font-semibold tracking-tight">Invitations</h1>
    <p v-if="loading" class="mt-4 text-sm text-muted">Loading invitations…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <form v-if="auth.user?.organizationId" class="mt-6 grid gap-4 rounded-2xl border border-line bg-card p-5 md:grid-cols-[1fr_160px_auto]" @submit.prevent="invite">
      <AppField v-model="form.email" label="Email" type="email" required />
      <AppField v-model="form.role" label="Role" :options="[{ value: 'member', label: 'Member' }, { value: 'admin', label: 'Admin' }]" />
      <div class="flex items-end"><AppButton type="submit">Invite</AppButton></div>
    </form>
    <h2 class="mt-8 text-xl font-semibold">Invitations for you</h2>
    <EmptyState v-if="!loading && mine.length === 0" class="mt-4" title="No open invitations" text="Invitations sent to your email appear here." />
    <ul v-else class="mt-4 grid gap-3">
      <li v-for="item in mine" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-panel p-4">
        <p>{{ item.organization?.name }} · {{ item.role }}</p>
        <div class="flex gap-2">
          <AppButton size="sm" @click="accept(item.token)">Accept</AppButton>
          <AppButton size="sm" variant="secondary" @click="decline(item.token)">Decline</AppButton>
        </div>
      </li>
    </ul>
    <h2 class="mt-8 text-xl font-semibold">Sent invitations</h2>
    <ul class="mt-4 grid gap-3">
      <li v-for="item in sent" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-panel p-4">
        <p>{{ item.email }} · {{ item.role }} · {{ item.open ? 'Open' : 'Closed' }}</p>
        <AppButton v-if="item.open" size="sm" variant="ghost" @click="revoke(item.id)">Revoke</AppButton>
      </li>
    </ul>
  </section>
</template>
