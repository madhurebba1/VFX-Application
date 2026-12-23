import type { AccountType } from '@/types'

export interface DashboardNavItem {
  to: string
  label: string
}

const shared: DashboardNavItem[] = [
  { to: '/dashboard', label: 'Overview' },
  { to: '/dashboard/profile', label: 'Profile' },
  { to: '/dashboard/messages', label: 'Messages' },
  { to: '/dashboard/notifications', label: 'Notifications' },
  { to: '/dashboard/settings', label: 'Settings' },
]

const provider: DashboardNavItem[] = [
  { to: '/dashboard/services', label: 'Services' },
  { to: '/dashboard/portfolio', label: 'Portfolio' },
  { to: '/dashboard/showreels', label: 'Showreels' },
  { to: '/dashboard/projects', label: 'Explore projects' },
  { to: '/dashboard/proposals', label: 'Proposals' },
  { to: '/dashboard/assignments', label: 'Assignments' },
  { to: '/dashboard/deliverables', label: 'Deliverables' },
]

export function dashboardNav(accountType: AccountType | undefined): DashboardNavItem[] {
  if (accountType === 'freelancer') {
    return [
      shared[0],
      { to: '/dashboard/profile', label: 'Profile' },
      ...provider,
      { to: '/dashboard/invitations', label: 'Invitations' },
      ...shared.slice(2),
    ]
  }

  if (accountType === 'team') {
    return [
      { to: '/dashboard', label: 'Team overview' },
      { to: '/dashboard/profile', label: 'Team profile' },
      { to: '/dashboard/members', label: 'Members' },
      { to: '/dashboard/invitations', label: 'Invitations' },
      ...provider,
      ...shared.slice(2),
    ]
  }

  if (accountType === 'studio') {
    return [
      { to: '/dashboard', label: 'Studio overview' },
      { to: '/dashboard/profile', label: 'Studio profile' },
      { to: '/dashboard/verification', label: 'Verification' },
      { to: '/dashboard/members', label: 'Members' },
      { to: '/dashboard/invitations', label: 'Invitations' },
      ...provider,
      { to: '/dashboard/my-projects', label: 'Projects' },
      { to: '/dashboard/production', label: 'Production' },
      { to: '/dashboard/payments', label: 'Payments' },
      ...shared.slice(2),
    ]
  }

  if (accountType === 'production') {
    return [
      { to: '/dashboard', label: 'Company overview' },
      { to: '/dashboard/profile', label: 'Company profile' },
      { to: '/dashboard/my-projects', label: 'Projects' },
      { to: '/dashboard/talent', label: 'Browse freelancers' },
      { to: '/dashboard/teams', label: 'Browse teams' },
      { to: '/dashboard/studios', label: 'Browse studios' },
      { to: '/dashboard/proposals', label: 'Proposals' },
      { to: '/dashboard/assignments', label: 'Assignments' },
      { to: '/dashboard/deliverables', label: 'Deliverables' },
      { to: '/dashboard/payments', label: 'Payments' },
      ...shared.slice(2),
    ]
  }

  return [
    { to: '/dashboard', label: 'Admin overview' },
    { to: '/dashboard/settings', label: 'Settings' },
  ]
}

export function dashboardTitle(accountType: AccountType | undefined): string {
  if (accountType === 'team') return 'Independent Team'
  if (accountType === 'studio') return 'VFX Studio'
  if (accountType === 'production') return 'Production Company'
  if (accountType === 'admin') return 'Administrator'
  return 'Freelancer'
}
