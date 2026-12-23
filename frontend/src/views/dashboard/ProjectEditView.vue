<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import { apiError } from '@/services/http'
import { fetchOwnedProject, updateOwnedProject } from '@/services/dashboard'
import { useUiStore } from '@/stores/ui'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const form = reactive({
  title: '',
  summary: '',
  overview: '',
  requirements: '',
  budget_min: '',
  budget_max: '',
  deadline: '',
  shot_count: '',
  timeline: '',
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const project = await fetchOwnedProject(String(route.params.slug))
    form.title = String(project.title ?? '')
    form.summary = String(project.summary ?? '')
    form.overview = String(project.overview ?? '')
    form.requirements = String(project.requirements ?? '')
    form.budget_min = project.budget_min != null ? String(project.budget_min) : ''
    form.budget_max = project.budget_max != null ? String(project.budget_max) : ''
    form.deadline = String(project.deadline ?? '')
    form.shot_count = project.shot_count != null ? String(project.shot_count) : ''
    form.timeline = String(project.timeline ?? '')
  } catch (cause) {
    error.value = apiError(cause)
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  try {
    await updateOwnedProject(String(route.params.slug), {
      title: form.title,
      summary: form.summary,
      overview: form.overview,
      requirements: form.requirements,
      budget_min: Number(form.budget_min),
      budget_max: Number(form.budget_max),
      deadline: form.deadline || null,
      shot_count: form.shot_count ? Number(form.shot_count) : null,
      timeline: form.timeline || null,
    })
    ui.notify('Project updated.')
    void router.push('/dashboard/my-projects')
  } catch (cause) {
    ui.notify(apiError(cause), 'error')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section>
    <h1 class="text-3xl font-semibold tracking-tight">Edit project</h1>
    <p v-if="loading" class="mt-6 text-sm text-muted">Loading project…</p>
    <p v-else-if="error" class="mt-6 text-sm text-muted">{{ error }}</p>
    <form v-else class="mt-6 grid gap-4 rounded-2xl border border-line bg-card p-5" @submit.prevent="save">
      <AppField v-model="form.title" label="Title" required />
      <AppField v-model="form.summary" label="Summary" multiline />
      <AppField v-model="form.overview" label="Overview" multiline />
      <AppField v-model="form.requirements" label="Requirements" multiline />
      <div class="grid gap-4 md:grid-cols-2">
        <AppField v-model="form.budget_min" label="Minimum INR" />
        <AppField v-model="form.budget_max" label="Maximum INR" />
        <AppField v-model="form.deadline" label="Deadline" type="date" />
        <AppField v-model="form.shot_count" label="Shot count" />
      </div>
      <AppField v-model="form.timeline" label="Timeline" />
      <div class="flex gap-2">
        <AppButton type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save project' }}</AppButton>
        <AppButton to="/dashboard/my-projects" variant="secondary">Cancel</AppButton>
      </div>
    </form>
  </section>
</template>
