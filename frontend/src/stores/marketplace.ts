import { ref, watch } from 'vue'
import { defineStore } from 'pinia'
import type { Project } from '@/types'
import { readStored } from '@/utils/validate'

export const useMarketplaceStore = defineStore('marketplace', () => {
  const postedProjects = ref<Project[]>(readStored('rebbastudio.projects', []))

  watch(postedProjects, (value) => {
    localStorage.setItem('rebbastudio.projects', JSON.stringify(value))
  }, { deep: true })

  function addProject(project: Project) {
    postedProjects.value = [project, ...postedProjects.value.filter((item) => item.slug !== project.slug)]
  }

  return { postedProjects, addProject }
})
