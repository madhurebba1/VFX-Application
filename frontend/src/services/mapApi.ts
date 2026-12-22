import type { AccountType, Capability, DemoUser, Project, ServiceOffering, Studio, StudioSize, Talent } from '@/types'

interface ApiOrganization {
  id: number
  name: string
  slug: string
  type?: string
  location?: string | null
  about?: string | null
  logo_url?: string | null
  cover_url?: string | null
  portfolio_images?: Array<{ id: number; title: string; url: string | null }>
  studio_profile?: {
    headline?: string | null
    about?: string | null
    team_size?: number | null
    size_category?: string | null
    founded?: string | null
    location?: string | null
    specializations?: string[]
    services?: string[]
  } | null
}

interface ApiUser {
  id: number
  name: string
  email?: string
  account_type: AccountType | 'independent_team' | 'vfx_studio' | 'production_company'
  can_hire: boolean
  can_provide_services: boolean
  email_verified?: boolean
  title?: string | null
  location?: string | null
  avatar_url?: string | null
  cover_url?: string | null
  portfolio_images?: Array<{ id: number; title: string; url: string | null }>
  provider_profile?: {
    slug: string
    title: string
    discipline?: string | null
    location?: string | null
    bio?: string | null
    short_description?: string | null
    years_experience?: number | null
    availability?: Talent['availability'] | null
    hourly_rate_min?: number | null
    hourly_rate_max?: number | null
    skills?: string[]
    software?: string[]
  } | null
  organizations?: ApiOrganization[]
}

interface ApiProject {
  id: number
  slug: string
  owner_id?: number
  organization_id?: number | null
  title: string
  summary: string
  overview: string
  requirements: string
  project_type: Project['projectType']
  status?: string
  budget_min: number
  budget_max: number
  currency?: string
  deadline?: string | null
  shot_count?: number | null
  timeline?: string | null
  nda_required: boolean
  skills?: string[]
  software?: string[]
  deliverables?: string[]
  published_at?: string | null
  thumbnail_url?: string | null
  category?: { name: string; slug: string } | null
  organization?: { name: string; location?: string | null } | null
  owner?: { name: string } | null
  attachments?: Array<{ original_name: string; mime?: string | null }>
}

interface ApiService {
  slug: string
  name: string
  summary: string
  description: string
  examples?: string[]
  tools?: string[]
  image_url?: string | null
  category?: { name: string; slug: string } | null
}

function portfolioItems(images: Array<{ id: number; title: string; url: string | null }> | undefined) {
  return (images ?? [])
    .filter((image) => Boolean(image.url))
    .map((image) => ({
      id: String(image.id),
      title: image.title,
      category: 'Portfolio',
      image: image.url ?? '',
      description: '',
    }))
}

const accountTypes: Record<string, AccountType> = {
  freelancer: 'freelancer',
  independent_team: 'team',
  vfx_studio: 'studio',
  production_company: 'production',
  admin: 'admin',
  team: 'team',
  studio: 'studio',
  production: 'production',
}

export function mapUser(user: ApiUser): DemoUser {
  const organization = user.organizations?.[0]
  const capabilities: Capability[] = []
  if (user.can_hire) capabilities.push('hire')
  if (user.can_provide_services) capabilities.push('provide')
  return {
    id: user.id,
    name: user.name,
    email: user.email ?? '',
    accountType: accountTypes[user.account_type] ?? 'freelancer',
    capabilities,
    organization: organization?.name ?? '',
    organizationId: organization?.id ?? null,
    title: user.title ?? user.provider_profile?.title ?? '',
    emailVerified: Boolean(user.email_verified),
  }
}

export function mapProject(project: ApiProject): Project {
  return {
    id: String(project.id),
    slug: project.slug,
    title: project.title,
    organization: project.organization?.name ?? project.owner?.name ?? '',
    organizationLocation: project.organization?.location ?? '',
    category: project.category?.name ?? '',
    summary: project.summary,
    overview: project.overview,
    requirements: project.requirements,
    thumbnail: project.thumbnail_url ?? '',
    skills: project.skills ?? [],
    software: project.software ?? [],
    budgetMin: Number(project.budget_min),
    budgetMax: Number(project.budget_max),
    currency: project.currency ?? '',
    deadline: project.deadline ?? '',
    postedAt: project.published_at ?? '',
    projectType: project.project_type,
    shotCount: project.shot_count ?? 0,
    deliverables: project.deliverables ?? [],
    timeline: project.timeline ?? '',
    ndaRequired: project.nda_required,
    attachments: (project.attachments ?? []).map((file) => ({
      name: file.original_name,
      kind: file.mime ?? 'File',
    })),
    ownerId: project.owner_id,
    organizationId: project.organization_id,
    status: project.status,
  }
}

export function mapTalent(user: ApiUser): Talent | null {
  const profile = user.provider_profile
  if (!profile) return null
  const min = profile.hourly_rate_min
  const max = profile.hourly_rate_max
  return {
    id: String(user.id),
    slug: profile.slug,
    name: user.name,
    title: profile.title,
    avatar: user.avatar_url ?? '',
    cover: user.cover_url ?? '',
    location: profile.location ?? '',
    skills: profile.skills ?? [],
    software: profile.software ?? [],
    categories: profile.discipline ? [profile.discipline] : [],
    experienceYears: profile.years_experience ?? 0,
    availability: profile.availability ?? 'available',
    bio: profile.bio ?? '',
    shortDescription: profile.short_description ?? '',
    portfolio: portfolioItems(user.portfolio_images),
    showreelPoster: user.cover_url ?? '',
    credits: [],
    rating: 0,
    reviewCount: 0,
    reviews: [],
    rate: min && max ? `$${min}–$${max}/hr` : '',
  }
}

export function mapStudio(organization: ApiOrganization): Studio {
  const profile = organization.studio_profile
  const size = profile?.size_category
  const sizeCategory: StudioSize = size === 'mid' || size === 'large' || size === 'boutique' ? size : 'boutique'
  return {
    id: String(organization.id),
    slug: organization.slug,
    name: organization.name,
    mark: organization.name.slice(0, 2).toUpperCase(),
    cover: organization.cover_url || organization.logo_url || '',
    location: profile?.location ?? organization.location ?? '',
    specializations: profile?.specializations ?? [],
    teamSize: profile?.team_size ?? 0,
    sizeCategory,
    founded: profile?.founded ?? '',
    description: profile?.headline ?? '',
    about: profile?.about ?? organization.about ?? '',
    portfolio: portfolioItems(organization.portfolio_images),
    showreelPoster: organization.cover_url ?? '',
    services: profile?.services ?? [],
    featuredProjects: [],
    team: [],
  }
}

export function mapService(service: ApiService): ServiceOffering {
  return {
    slug: service.slug,
    name: service.name,
    summary: service.summary,
    description: service.description,
    image: service.image_url ?? '',
    examples: service.examples ?? [],
    tools: service.tools ?? [],
  }
}
