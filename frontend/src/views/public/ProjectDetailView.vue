<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft, Paperclip } from '@lucide/vue'
import ProjectManagePanel from '@/components/forms/ProjectManagePanel.vue'
import ProposalDialog from '@/components/forms/ProposalDialog.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppModal from '@/components/ui/AppModal.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchMyProposal, fetchProject, type ApiProposal } from '@/services/catalog'
import { isDemoCatalog } from '@/data/demoCatalog'
import { useAuthStore } from '@/stores/auth'
import type { ProjectAttachment } from '@/types'
import { formatBudget, formatDate, projectTypeLabel } from '@/utils/format'

const route = useRoute()
const auth = useAuthStore()
const slug = computed(() => String(route.params.slug ?? ''))
const { data: project, loading, error, load } = useAsyncData(() => fetchProject(slug.value), slug)
const proposalOpen = ref(false)
const attachment = ref<ProjectAttachment | null>(null)
const mine = ref<ApiProposal | null>(null)

watch(() => `${slug.value}:${auth.user?.id ?? ''}`, async () => {
  if (!auth.user) {
    mine.value = null
    return
  }
  try {
    mine.value = await fetchMyProposal(slug.value, auth.user.id)
  } catch {
    mine.value = null
  }
}, { immediate: true })

const activeProposal = computed(() => mine.value && mine.value.status !== 'declined' ? mine.value : null)
const isDemoProject = computed(() => project.value ? isDemoCatalog([project.value]) : false)
const canApply = computed(() => project.value?.status === 'open' && !isDemoProject.value)
</script>

<template>
  <Container class="py-10 md:py-14">
    <RouterLink to="/projects" class="inline-flex items-center gap-2 text-sm text-muted hover:text-foam">
      <ArrowLeft class="size-4" />
      All projects
    </RouterLink>

    <div v-if="loading" class="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
      <SkeletonCard />
      <SkeletonCard />
    </div>
    <EmptyState v-else-if="error" class="mt-8" title="The project could not be loaded" :text="error">
      <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="load">Try again</button>
    </EmptyState>
    <EmptyState v-else-if="!project" class="mt-8" title="This project is not on the board" text="It may have been removed from the project board.">
      <AppButton to="/projects">Browse projects</AppButton>
    </EmptyState>

    <div v-else class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
      <article class="min-w-0">
        <MediaFrame :src="project.thumbnail" :alt="project.title" class="aspect-[16/8] rounded-2xl border border-line" />
        <div class="mt-6 flex flex-wrap items-center gap-2">
          <AppBadge v-if="isDemoProject" tone="warn">Illustrative demo — not a live opportunity</AppBadge>
          <AppBadge tone="brand">{{ project.category }}</AppBadge>
          <AppBadge>{{ projectTypeLabel[project.projectType] }}</AppBadge>
          <AppBadge v-if="project.ndaRequired" tone="warn">NDA required</AppBadge>
        </div>
        <h1 class="mt-4 text-3xl font-semibold tracking-tight md:text-4xl">{{ project.title }}</h1>
        <p class="mt-3 text-base leading-7 text-muted">{{ project.summary }}</p>

        <section class="mt-10">
          <h2 class="text-xl font-semibold">Project overview</h2>
          <p class="mt-3 text-sm leading-7 text-muted">{{ project.overview }}</p>
        </section>
        <section class="mt-8">
          <h2 class="text-xl font-semibold">Production requirements</h2>
          <p class="mt-3 text-sm leading-7 text-muted">{{ project.requirements }}</p>
        </section>
        <section class="mt-8 grid gap-6 sm:grid-cols-2">
          <div>
            <h2 class="text-sm font-semibold uppercase tracking-[0.14em] text-muted">Required skills</h2>
            <ul class="mt-3 flex flex-wrap gap-2">
              <li v-for="skill in project.skills" :key="skill" class="rounded-full bg-card px-3 py-1 text-sm">{{ skill }}</li>
            </ul>
          </div>
          <div>
            <h2 class="text-sm font-semibold uppercase tracking-[0.14em] text-muted">Required software</h2>
            <ul class="mt-3 flex flex-wrap gap-2">
              <li v-for="tool in project.software" :key="tool" class="rounded-full bg-card px-3 py-1 text-sm">{{ tool }}</li>
            </ul>
          </div>
        </section>
        <section class="mt-8">
          <h2 class="text-xl font-semibold">Deliverables</h2>
          <ul class="mt-3 space-y-2 text-sm text-muted">
            <li v-for="item in project.deliverables" :key="item">{{ item }}</li>
          </ul>
        </section>
        <section class="mt-8">
          <h2 class="text-xl font-semibold">Attachments preview</h2>
          <ul class="mt-3 grid gap-3 sm:grid-cols-2">
            <li v-for="file in project.attachments" :key="file.name">
              <button type="button" class="flex w-full items-center gap-3 rounded-2xl border border-line bg-card px-4 py-3 text-left hover:border-zinc-500" @click="attachment = file">
                <Paperclip class="size-4 text-ice" />
                <span>
                  <span class="block text-sm font-medium">{{ file.name }}</span>
                  <span class="block text-xs text-muted">{{ file.kind }}</span>
                </span>
              </button>
            </li>
          </ul>
          <p v-if="project.attachments.length === 0" class="mt-3 text-sm text-muted">No files were attached to this listing.</p>
        </section>
      </article>

      <aside class="space-y-4 lg:sticky lg:top-24">
        <div class="rounded-2xl border border-line bg-card p-5">
          <p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Estimated budget</p>
          <p class="mt-2 text-2xl font-semibold">{{ formatBudget(project.budgetMin, project.budgetMax, project.currency) }}</p>
          <dl class="mt-5 space-y-3 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-muted">Deadline</dt><dd>{{ formatDate(project.deadline) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Timeline</dt><dd class="text-right">{{ project.timeline }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Shot count</dt><dd>{{ project.shotCount }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Posted</dt><dd>{{ formatDate(project.postedAt) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">NDA</dt><dd>{{ project.ndaRequired ? 'Required before materials' : 'Not required' }}</dd></div>
          </dl>
          <p v-if="isDemoProject" class="mt-6 rounded-xl border border-line bg-panel p-3 text-xs leading-5 text-muted">This sample brief is displayed to demonstrate the marketplace. Proposal submission is disabled for demo content.</p>
          <AppButton v-if="canApply" class="mt-6" block type="button" @click="proposalOpen = true">
            {{ activeProposal ? 'View submitted proposal' : 'Apply / Submit Proposal' }}
          </AppButton>
          <p v-else class="mt-6 text-sm text-muted">This project is not accepting proposals.</p>
          <p v-if="activeProposal" class="mt-3 text-sm text-muted">Your proposal is {{ activeProposal.status }}.</p>
        </div>
        <ProjectManagePanel
          :project-slug="slug"
          :project-title="project.title"
          :owner-id="project.ownerId"
          :organization-id="project.organizationId"
          :estimated-budget="formatBudget(project.budgetMin, project.budgetMax, project.currency)"
        />
        <div class="rounded-2xl border border-line bg-panel p-5">
          <p class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Organization</p>
          <h2 class="mt-2 text-lg font-semibold">{{ project.organization }}</h2>
          <p class="mt-1 text-sm text-muted">{{ project.organizationLocation }}</p>
        </div>
      </aside>
    </div>

    <ProposalDialog
      :open="proposalOpen"
      :project-slug="slug"
      :project-title="project?.title ?? 'Project'"
      :estimated-budget="project ? formatBudget(project.budgetMin, project.budgetMax, project.currency) : ''"
      :current="mine"
      @close="proposalOpen = false"
      @submitted="mine = $event"
    />
    <AppModal :open="Boolean(attachment)" :title="attachment?.name ?? 'Attachment'" @close="attachment = null">
      <p class="text-sm leading-6 text-muted">
        This {{ attachment?.kind.toLowerCase() }} is attached to the listing. Private file download is limited to accounts authorized for the project.
      </p>
      <AppButton class="mt-5" type="button" variant="secondary" @click="attachment = null">Close preview</AppButton>
    </AppModal>
  </Container>
</template>
