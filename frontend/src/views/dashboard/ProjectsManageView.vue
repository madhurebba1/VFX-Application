<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { apiError } from '@/services/http'
import { closeProject, fetchMineProjects, publishExistingProject, reopenProject } from '@/services/dashboard'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
const items = ref<Array<{ id: number; slug: string; title: string; status: string }>>([])
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    items.value = await fetchMineProjects()
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function publish(slug: string) {
  try {
    await publishExistingProject(slug)
    ui.notify('Project published.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function reopen(slug: string) {
  try {
    await reopenProject(slug)
    ui.notify('Project reopened as a draft.')
    await load()
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  }
}

async function close(slug: string) {
  if (!window.confirm('Close this project?')) return
  try {
    await closeProject(slug)
    ui.notify('Project closed.')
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
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-3xl font-semibold tracking-tight">Projects</h1>
        <p class="mt-2 text-sm text-muted">Draft, publish, and close projects you own or manage.</p>
      </div>
      <AppButton to="/post-project">Create project</AppButton>
    </div>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading projects…</p>
    <p v-else-if="error" class="mt-4 text-sm text-muted">{{ error }}</p>
    <EmptyState v-else-if="items.length === 0" class="mt-6" title="No projects" text="Create a VFX project to start receiving proposals." />
    <ul v-else class="mt-6 grid gap-3">
      <li v-for="item in items" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-card p-4">
        <div>
          <p class="font-semibold">{{ item.title }}</p>
          <p class="text-sm text-muted">{{ item.status }}</p>
        </div>
        <div class="flex gap-2">
          <AppButton size="sm" variant="secondary" :to="`/projects/${item.slug}`">Open</AppButton>
          <AppButton size="sm" variant="secondary" :to="`/dashboard/my-projects/${item.slug}/edit`">Edit</AppButton>
          <AppButton v-if="item.status === 'draft'" size="sm" @click="publish(item.slug)">Publish</AppButton>
          <AppButton v-if="item.status === 'open' || item.status === 'in_review'" size="sm" variant="ghost" @click="close(item.slug)">Close</AppButton>
          <AppButton v-if="item.status === 'cancelled'" size="sm" variant="secondary" @click="reopen(item.slug)">Reopen</AppButton>
        </div>
      </li>
    </ul>
  </section>
</template>
