<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppField from '@/components/ui/AppField.vue'
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { categories } from '@/data/categories'
import { publishProject } from '@/services/catalog'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { Project, ProjectType } from '@/types'
import { projectTypeLabel } from '@/utils/format'
import { still } from '@/utils/media'
import { required, slugify, splitList } from '@/utils/validate'

const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const submitting = ref(false)
const nda = ref(true)
const errors = reactive<Record<string, string>>({})

const form = reactive({
  title: '',
  organization: auth.user?.organization ?? '',
  location: '',
  category: '',
  projectType: 'feature',
  summary: '',
  overview: '',
  requirements: '',
  skills: '',
  software: '',
  budgetMin: '',
  budgetMax: '',
  deadline: '',
  shotCount: '',
  timeline: '',
  deliverables: '',
})

const categoryOptions = categories.map((item) => ({ value: item.name, label: item.name }))
const typeOptions = (Object.keys(projectTypeLabel) as ProjectType[]).map((value) => ({
  value,
  label: projectTypeLabel[value],
}))

function numberError(value: string, label: string): string {
  if (!value.trim()) return `${label} is required.`
  const amount = Number(value)
  if (!Number.isFinite(amount) || amount <= 0) return `${label} must be a positive number.`
  return ''
}

async function submit() {
  errors.title = required(form.title, 'Project title')
  errors.organization = required(form.organization, 'Organization')
  errors.location = required(form.location, 'Location')
  errors.category = required(form.category, 'Category')
  errors.summary = form.summary.trim().length < 20 ? 'Add a short summary of at least 20 characters.' : ''
  errors.overview = required(form.overview, 'Overview')
  errors.requirements = required(form.requirements, 'Production requirements')
  errors.skills = required(form.skills, 'Required skills')
  errors.software = required(form.software, 'Software')
  errors.budgetMin = numberError(form.budgetMin, 'Minimum budget')
  errors.budgetMax = numberError(form.budgetMax, 'Maximum budget')
  if (!errors.budgetMin && !errors.budgetMax && Number(form.budgetMax) < Number(form.budgetMin)) {
    errors.budgetMax = 'Maximum budget must be at least the minimum.'
  }
  errors.deadline = required(form.deadline, 'Deadline')
  errors.shotCount = numberError(form.shotCount, 'Shot count')
  errors.timeline = required(form.timeline, 'Timeline')
  errors.deliverables = required(form.deliverables, 'Deliverables')
  if (Object.values(errors).some(Boolean)) return

  const slug = `${slugify(form.title)}-${Date.now().toString().slice(-4)}`
  const project: Project = {
    id: `local-${slug}`,
    slug,
    title: form.title.trim(),
    organization: form.organization.trim(),
    organizationLocation: form.location.trim(),
    category: form.category,
    summary: form.summary.trim(),
    overview: form.overview.trim(),
    requirements: form.requirements.trim(),
    thumbnail: still.stage,
    skills: splitList(form.skills),
    software: splitList(form.software),
    budgetMin: Number(form.budgetMin),
    budgetMax: Number(form.budgetMax),
    deadline: form.deadline,
    postedAt: new Date().toISOString(),
    projectType: form.projectType as ProjectType,
    shotCount: Number(form.shotCount),
    deliverables: splitList(form.deliverables),
    timeline: form.timeline.trim(),
    ndaRequired: nda.value,
    attachments: [],
  }

  submitting.value = true
  try {
    await publishProject(project)
    ui.notify('Project posted to this preview.')
    void router.push(`/projects/${project.slug}`)
  } catch (cause) {
    ui.notify(cause instanceof Error ? cause.message : 'The project could not be posted.', 'error')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Hire"
      title="Post a Project"
      text="Publish a VFX package on the preview board. The listing is stored in this browser and opens on its own project page."
    />
    <Container class="max-w-3xl py-12">
      <p v-if="!auth.user" class="mb-6 rounded-2xl border border-line bg-card px-4 py-3 text-sm text-muted">
        You can post as a guest.
        <RouterLink to="/login?redirect=/post-project" class="font-semibold text-foam hover:text-ice">Login</RouterLink>
        or
        <RouterLink to="/register?type=production&capability=hire" class="font-semibold text-foam hover:text-ice">register a production</RouterLink>
        to attach the listing to an account.
      </p>
      <form class="space-y-5" @submit.prevent="submit">
        <AppField v-model="form.title" label="Project title" required :error="errors.title" placeholder="Sequence or film name" />
        <div class="grid gap-5 sm:grid-cols-2">
          <AppField v-model="form.organization" label="Organization" required :error="errors.organization" />
          <AppField v-model="form.location" label="Organization location" required :error="errors.location" placeholder="City, Country" />
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
          <AppField v-model="form.category" label="VFX category" :options="categoryOptions" placeholder="Select a category" required :error="errors.category" />
          <AppField v-model="form.projectType" label="Project type" :options="typeOptions" required />
        </div>
        <AppField v-model="form.summary" label="Short description" multiline :rows="3" required :error="errors.summary" />
        <AppField v-model="form.overview" label="Project overview" multiline required :error="errors.overview" />
        <AppField v-model="form.requirements" label="Production requirements" multiline required :error="errors.requirements" />
        <AppField v-model="form.skills" label="Required skills" required :error="errors.skills" placeholder="Comma-separated" />
        <AppField v-model="form.software" label="Software requirements" required :error="errors.software" placeholder="Nuke, Houdini" />
        <div class="grid gap-5 sm:grid-cols-2">
          <AppField v-model="form.budgetMin" label="Budget minimum (USD)" type="number" required :error="errors.budgetMin" />
          <AppField v-model="form.budgetMax" label="Budget maximum (USD)" type="number" required :error="errors.budgetMax" />
        </div>
        <div class="grid gap-5 sm:grid-cols-3">
          <AppField v-model="form.deadline" label="Deadline" type="date" required :error="errors.deadline" />
          <AppField v-model="form.shotCount" label="Shot count" type="number" required :error="errors.shotCount" />
          <AppField v-model="form.timeline" label="Timeline" required :error="errors.timeline" placeholder="6 weeks" />
        </div>
        <AppField v-model="form.deliverables" label="Deliverables" required :error="errors.deliverables" placeholder="Comma-separated" />
        <label class="flex items-start gap-3 text-sm">
          <input v-model="nda" type="checkbox" class="mt-0.5 size-4 accent-violet-500" />
          <span>NDA required before reference materials are shared.</span>
        </label>
        <AppButton type="submit" :disabled="submitting">{{ submitting ? 'Publishing…' : 'Publish project' }}</AppButton>
      </form>
    </Container>
  </div>
</template>
