import { ref, watch } from 'vue'
import { defineStore } from 'pinia'
import type { Project, Proposal } from '@/types'
import { readStored } from '@/utils/validate'

export const useMarketplaceStore = defineStore('marketplace', () => {
  const postedProjects = ref<Project[]>(readStored('rebbastudio.projects', []))
  const proposals = ref<Record<string, Proposal>>(readStored('rebbastudio.proposals', {}))

  watch(postedProjects, (value) => {
    localStorage.setItem('rebbastudio.projects', JSON.stringify(value))
  }, { deep: true })

  watch(proposals, (value) => {
    localStorage.setItem('rebbastudio.proposals', JSON.stringify(value))
  }, { deep: true })

  function addProject(project: Project) {
    postedProjects.value = [project, ...postedProjects.value.filter((item) => item.slug !== project.slug)]
  }

  function saveProposal(proposal: Proposal) {
    proposals.value = { ...proposals.value, [proposal.projectSlug]: proposal }
  }

  function proposalFor(slug: string): Proposal | null {
    return proposals.value[slug] ?? null
  }

  return { postedProjects, proposals, addProject, saveProposal, proposalFor }
})
