export type AccountType = 'freelancer' | 'team' | 'studio' | 'production' | 'admin'
export type Capability = 'hire' | 'provide'
export type Availability = 'available' | 'limited' | 'booked'
export type ProjectType = 'feature' | 'commercial' | 'episodic' | 'game' | 'short'
export type StudioSize = 'boutique' | 'mid' | 'large'
export type ViewMode = 'grid' | 'list'

export interface PortfolioItem {
  id: string
  title: string
  category: string
  image: string
  description: string
}

export interface Review {
  id: string
  author: string
  role: string
  organization: string
  rating: number
  quote: string
  date: string
}

export interface Credit {
  id: string
  title: string
  client: string
  year: string
  role: string
  image: string
}

export interface Talent {
  id: string
  slug: string
  name: string
  title: string
  avatar: string
  cover: string
  location: string
  skills: string[]
  software: string[]
  categories: string[]
  experienceYears: number
  availability: Availability
  bio: string
  shortDescription: string
  portfolio: PortfolioItem[]
  showreelPoster: string
  credits: Credit[]
  rating: number
  reviewCount: number
  reviews: Review[]
  rate: string
}

export interface StudioProject {
  title: string
  category: string
  image: string
  year: string
}

export interface StudioMember {
  name: string
  role: string
}

export interface Studio {
  id: string
  slug: string
  name: string
  mark: string
  cover: string
  location: string
  specializations: string[]
  teamSize: number
  sizeCategory: StudioSize
  founded: string
  description: string
  about: string
  portfolio: PortfolioItem[]
  showreelPoster: string
  services: string[]
  featuredProjects: StudioProject[]
  team: StudioMember[]
}

export interface ProjectAttachment {
  name: string
  kind: string
}

export interface Project {
  id: string
  slug: string
  title: string
  organization: string
  organizationLocation: string
  category: string
  summary: string
  overview: string
  requirements: string
  thumbnail: string
  skills: string[]
  software: string[]
  budgetMin: number
  budgetMax: number
  currency: string
  deadline: string
  postedAt: string
  projectType: ProjectType
  shotCount: number
  deliverables: string[]
  timeline: string
  ndaRequired: boolean
  attachments: ProjectAttachment[]
  ownerId?: number
  organizationId?: number | null
  status?: string
}

export interface ServiceOffering {
  slug: string
  name: string
  summary: string
  description: string
  image: string
  examples: string[]
  tools: string[]
}

export interface Category {
  slug: string
  name: string
  description: string
  image: string
}

export interface Testimonial {
  id: string
  quote: string
  name: string
  role: string
  organization: string
}

export interface FaqItem {
  question: string
  answer: string
}

export interface DemoUser {
  id: number
  name: string
  email: string
  accountType: AccountType
  capabilities: Capability[]
  organization: string
  organizationId: number | null
  title: string
  emailVerified: boolean
}

export interface Proposal {
  projectSlug: string
  name: string
  email: string
  role: string
  letter: string
  rate: string
  amount: number
  currency: string
  organizationId?: number | null
  availability: string
  submittedAt: string
}

export interface ContactPayload {
  name: string
  email: string
  subject: string
  message: string
}

export interface NavItem {
  to: string
  label: string
  exact: boolean
}
