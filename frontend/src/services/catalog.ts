import { services as seedServices } from '@/data/content'
import { projects as seedProjects } from '@/data/projects'
import { studios as seedStudios } from '@/data/studios'
import { talent as seedTalent } from '@/data/talent'
import { useMarketplaceStore } from '@/stores/marketplace'
import type { ContactPayload, Project, Proposal, ServiceOffering, Studio, Talent } from '@/types'

/**
 * Public catalog access.
 * When VITE_API_BASE_URL is set, these calls target the Laravel API.
 * Otherwise they serve the local preview data and browser-only submissions.
 *
 * Planned routes:
 * GET  /api/talent
 * GET  /api/studios
 * GET  /api/projects
 * GET  /api/services
 * POST /api/contact
 * POST /api/projects
 * POST /api/projects/:slug/proposals
 */

function apiBase(): string {
  const value = import.meta.env.VITE_API_BASE_URL
  return typeof value === 'string' ? value.replace(/\/$/, '') : ''
}

async function loadList<T>(path: string, fallback: T[]): Promise<T[]> {
  const base = apiBase()
  if (!base) return structuredClone(fallback)
  const response = await fetch(`${base}${path}`, { headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('The catalog could not be loaded.')
  return (await response.json()) as T[]
}

async function postJson(path: string, body: unknown): Promise<void> {
  const base = apiBase()
  if (!base) return
  const response = await fetch(`${base}${path}`, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(body),
  })
  if (!response.ok) throw new Error('The request was not accepted.')
}

export async function fetchTalent(): Promise<Talent[]> {
  return loadList('/api/talent', seedTalent)
}

export async function fetchTalentProfile(slug: string): Promise<Talent | null> {
  const list = await fetchTalent()
  return list.find((item) => item.slug === slug) ?? null
}

export async function fetchStudios(): Promise<Studio[]> {
  const list = await loadList('/api/studios', seedStudios)
  return list
}

export async function fetchStudioProfile(slug: string): Promise<Studio | null> {
  const list = await fetchStudios()
  return list.find((item) => item.slug === slug) ?? null
}

export async function fetchProjects(): Promise<Project[]> {
  const remote = await loadList('/api/projects', seedProjects)
  if (apiBase()) return remote
  const posted = useMarketplaceStore().postedProjects
  const seen = new Set(remote.map((item) => item.slug))
  return [...posted.filter((item) => !seen.has(item.slug)), ...remote]
}

export async function fetchProject(slug: string): Promise<Project | null> {
  const list = await fetchProjects()
  return list.find((item) => item.slug === slug) ?? null
}

export async function fetchServices(): Promise<ServiceOffering[]> {
  return loadList('/api/services', seedServices)
}

export async function submitContact(payload: ContactPayload): Promise<void> {
  await postJson('/api/contact', payload)
}

export async function submitProposal(proposal: Proposal): Promise<void> {
  if (apiBase()) {
    await postJson(`/api/projects/${proposal.projectSlug}/proposals`, proposal)
    return
  }
  useMarketplaceStore().saveProposal(proposal)
}

export async function publishProject(project: Project): Promise<void> {
  if (apiBase()) {
    await postJson('/api/projects', project)
    return
  }
  useMarketplaceStore().addProject(project)
}
