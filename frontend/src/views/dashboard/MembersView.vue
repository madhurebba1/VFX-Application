<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { fetchMembers, removeMember, updateMemberRole, type MemberRecord } from '@/services/dashboard'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const ui = useUiStore()
const members = ref<MemberRecord[]>([])
const loading = ref(true)
const error = ref('')

async function load() {
  if (!auth.user?.organizationId) {
    loading.value = false
    error.value = 'No organization is attached to this account.'
    return
  }
  loading.value = true
  error.value = ''
  try {
    members.value = await fetchMembers(auth.user.organizationId)
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function changeRole(member: MemberRecord, role: string) {
  if (!auth.user?.organizationId) return
  try {
    await updateMemberRole(auth.user.organizationId, member.id, role)
    ui.notify('Role updated.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function remove(member: MemberRecord) {
  if (!auth.user?.organizationId || !window.confirm(`Remove ${member.user.name}?`)) return
  try {
    await removeMember(auth.user.organizationId, member.id)
    ui.notify('Member removed.')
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
    <h1 class="text-3xl font-semibold tracking-tight">Members</h1>
    <p class="mt-2 text-sm text-muted">Owners and admins can manage membership. The owner cannot be removed here.</p>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading members…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="members.length === 0" class="mt-6" title="No members" text="Invite a colleague from the invitations page." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="member in members" :key="member.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-card p-4">
        <div>
          <p class="font-semibold">{{ member.user.name }}</p>
          <p class="text-sm text-muted">{{ member.user.email }} · {{ member.role }}</p>
        </div>
        <div v-if="member.role !== 'owner'" class="flex gap-2">
          <AppButton size="sm" variant="secondary" @click="changeRole(member, member.role === 'admin' ? 'member' : 'admin')">
            {{ member.role === 'admin' ? 'Make member' : 'Make admin' }}
          </AppButton>
          <AppButton size="sm" variant="ghost" @click="remove(member)">Remove</AppButton>
        </div>
      </li>
    </ul>
  </section>
</template>
