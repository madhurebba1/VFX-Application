import type { NavItem } from '@/types'

export const primaryNav: NavItem[] = [
  { to: '/', label: 'Home', exact: true },
  { to: '/talent', label: 'Explore Talent', exact: false },
  { to: '/teams', label: 'Explore Teams', exact: false },
  { to: '/studios', label: 'Explore Studios', exact: false },
  { to: '/projects', label: 'Explore Projects', exact: false },
  { to: '/services', label: 'Services', exact: true },
  { to: '/about', label: 'About Us', exact: true },
]

export const footerExplore: NavItem[] = [
  { to: '/talent', label: 'Explore Talent', exact: false },
  { to: '/teams', label: 'Explore Teams', exact: false },
  { to: '/studios', label: 'Explore Studios', exact: false },
  { to: '/projects', label: 'Explore Projects', exact: false },
  { to: '/services', label: 'Services', exact: true },
]

export const footerCompany: NavItem[] = [
  { to: '/about', label: 'About Us', exact: true },
  { to: '/contact', label: 'Contact Us', exact: true },
  { to: '/faq', label: 'FAQ', exact: true },
  { to: '/privacy', label: 'Privacy Policy', exact: true },
  { to: '/terms', label: 'Terms and Conditions', exact: true },
]
