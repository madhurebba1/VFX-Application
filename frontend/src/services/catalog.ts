import type { ContactPayload, Project, Proposal, ServiceOffering, Studio, Talent } from '@/types'
import { apiError, getOnce, http } from '@/services/http'
import { mapProject, mapService, mapStudio, mapTalent } from '@/services/mapApi'

interface Page<T> {
  data: T[]
  meta?: { last_page?: number }
}

async function collect<T>(path: string): Promise<T[]> {
  const first = await getOnce<Page<T>>(path, { params: { per_page: 50, page: 1 } })
  const rows = [...first.data.data]
  const last = first.data.meta?.last_page ?? 1
  for (let page = 2; page <= last; page += 1) {
    const next = await getOnce<Page<T>>(path, { params: { per_page: 50, page } })
    rows.push(...next.data.data)
  }
  return rows
}

export async function fetchTalent(): Promise<Talent[]> {
  const users = await collect<Parameters<typeof mapTalent>[0]>(`/api/v1/providers`)
  return users.map(mapTalent).filter((item): item is Talent => item !== null)
}

export async function fetchTalentProfile(slug: string): Promise<Talent | null> {
  try {
    const response = await getOnce<{ data: Parameters<typeof mapTalent>[0] }>(`/api/v1/providers/${slug}`)
    return mapTalent(response.data.data)
  } catch (cause) {
    if (apiStatus(cause) === 404) return null
    throw new Error(apiError(cause))
  }
}

export async function fetchStudios(): Promise<Studio[]> {
  const studios = await collect<Parameters<typeof mapStudio>[0]>(`/api/v1/studios`)
  return studios.map(mapStudio)
}

export async function fetchTeams(): Promise<Studio[]> {
  const teams = await collect<Parameters<typeof mapStudio>[0]>(`/api/v1/organizations?type=independent_team`)
  return teams.map(mapStudio)
}

export async function fetchTeamProfile(slug: string): Promise<Studio | null> {
  try {
    const response = await getOnce<{ data: Parameters<typeof mapStudio>[0] & { type?: string } }>(`/api/v1/organizations/${slug}`)
    if (response.data.data.type && response.data.data.type !== 'independent_team') return null
    return mapStudio(response.data.data)
  } catch (cause) {
    if (apiStatus(cause) === 404) return null
    throw new Error(apiError(cause))
  }
}

export async function fetchStudioProfile(slug: string): Promise<Studio | null> {
  try {
    const response = await getOnce<{ data: Parameters<typeof mapStudio>[0] }>(`/api/v1/studios/${slug}`)
    return mapStudio(response.data.data)
  } catch (cause) {
    if (apiStatus(cause) === 404) return null
    throw new Error(apiError(cause))
  }
}

export async function fetchProjects(): Promise<Project[]> {
  const projects = await collect<Parameters<typeof mapProject>[0]>(`/api/v1/projects`)
  return projects.map(mapProject)
}

export async function fetchProject(slug: string): Promise<Project | null> {
  try {
    const response = await getOnce<{ data: Parameters<typeof mapProject>[0] }>(`/api/v1/projects/${slug}`)
    return mapProject(response.data.data)
  } catch (cause) {
    if (apiStatus(cause) === 404) return null
    throw new Error(apiError(cause))
  }
}

export async function fetchServices(): Promise<ServiceOffering[]> {
  const services = await collect<Parameters<typeof mapService>[0]>(`/api/v1/services`)
  return services.map(mapService)
}

export async function submitContact(payload: ContactPayload): Promise<void> {
  await http.post('/api/v1/contact', payload)
}

export async function submitProposal(proposal: Proposal): Promise<ApiProposal> {
  const availability = proposal.availability === 'limited' || proposal.availability === 'booked'
    ? proposal.availability
    : 'available'
  const response = await http.post<{ data: ApiProposal }>(`/api/v1/projects/${proposal.projectSlug}/proposals`, {
    role_title: proposal.role,
    letter: proposal.letter,
    rate: proposal.rate || null,
    estimated_cost: proposal.amount,
    currency: 'INR',
    availability,
    organization_id: proposal.organizationId ?? undefined,
  })
  return response.data.data
}

export async function publishProject(project: Project & { categorySlug: string }): Promise<Project> {
  const response = await http.post<{ data: Parameters<typeof mapProject>[0] }>('/api/v1/projects', {
    title: project.title,
    summary: project.summary,
    overview: project.overview,
    requirements: project.requirements,
    category: project.categorySlug,
    project_type: project.projectType,
    status: 'open',
    budget_min: project.budgetMin,
    budget_max: project.budgetMax,
    currency: 'INR',
    deadline: project.deadline,
    shot_count: project.shotCount,
    timeline: project.timeline,
    nda_required: project.ndaRequired,
    skills: project.skills,
    software: project.software,
    deliverables: project.deliverables,
    organization_id: project.organizationId,
  })
  return mapProject(response.data.data)
}

export interface ApiProposal {
  id: number
  status: string
  role_title: string
  letter: string
  rate?: string | null
  estimated_cost?: number | null
  estimated_days?: number | null
  currency?: string | null
  availability?: string | null
  user?: { id: number; name: string }
  project?: { slug: string; title?: string }
}

export async function fetchProjectProposals(slug: string, fresh = false): Promise<ApiProposal[]> {
  const url = `/api/v1/projects/${slug}/proposals`
  const response = fresh
    ? await http.get<{ data: ApiProposal[] }>(url)
    : await getOnce<{ data: ApiProposal[] }>(url)
  return response.data.data
}

export async function fetchMyProposal(slug: string, userId: number): Promise<ApiProposal | null> {
  const response = await getOnce<{ data: ApiProposal[] }>('/api/v1/proposals', { params: { per_page: 50 } })
  return response.data.data.find((item) => item.project?.slug === slug && item.user?.id === userId) ?? null
}

export async function updateProposalStatus(id: number, status: 'shortlisted' | 'declined' | 'accepted') {
  const response = await http.patch<{ data: { assignment?: { id: number } } }>(`/api/v1/proposals/${id}/status`, { status })
  return response.data.data
}

export interface ApiAssignment {
  id: number
  status: string
  project_id: number
  agreed_budget?: number | null
  currency?: string | null
  accepted_at?: string | null
  payer?: { user_id?: number | null; organization_id?: number | null; name?: string | null; organization_name?: string | null }
  payee?: { user_id?: number | null; organization_id?: number | null; type?: string | null; name?: string | null; organization_name?: string | null }
  deadline?: string | null
  terms?: { role_title?: string | null; letter?: string | null; availability?: string | null; estimated_days?: number | null }
  assignee?: { id: number }
  project?: { slug: string; title?: string; owner_id?: number; organization_id?: number | null }
}

export async function fetchMyAssignments(fresh = false): Promise<ApiAssignment[]> {
  const response = fresh
    ? await http.get<{ data: ApiAssignment[] }>('/api/v1/assignments')
    : await getOnce<{ data: ApiAssignment[] }>('/api/v1/assignments')
  return response.data.data
}

export async function submitDeliverable(assignmentId: number, title: string, notes: string, file: File) {
  const body = new FormData()
  body.append('title', title)
  body.append('notes', notes)
  body.append('file', file)
  await http.post(`/api/v1/assignments/${assignmentId}/deliverables`, body)
}

export async function reviewDeliverable(id: number, status: 'accepted' | 'revision_requested' | 'rejected', reviewNotes: string) {
  await http.patch(`/api/v1/deliverables/${id}`, { status, review_notes: reviewNotes })
}

export async function completeAssignment(id: number) {
  await http.patch(`/api/v1/assignments/${id}`, { status: 'completed' })
}

export async function submitReview(payload: {
  assignment_id: number
  subject_user_id?: number
  subject_organization_id?: number
  rating: number
  body: string
}) {
  await http.post('/api/v1/reviews', payload)
}

function apiStatus(cause: unknown): number | undefined {
  if (typeof cause === 'object' && cause && 'response' in cause) {
    const response = (cause as { response?: { status?: number } }).response
    return response?.status
  }
  return undefined
}
