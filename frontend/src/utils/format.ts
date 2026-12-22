import type { Availability, ProjectType, StudioSize } from '@/types'

const dates = new Intl.DateTimeFormat('en-US', {
  month: 'short',
  day: 'numeric',
  year: 'numeric',
})

export function formatMoney(value: number, currency: string): string {
  const code = currency.trim().toUpperCase()
  if (code === 'INR' || code === 'USD') {
    return new Intl.NumberFormat(code === 'INR' ? 'en-IN' : 'en-US', {
      style: 'currency',
      currency: code,
      maximumFractionDigits: 0,
    }).format(value)
  }

  const amount = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(value)
  return code ? `${code} ${amount}` : amount
}

export function formatBudget(min: number, max: number, currency: string): string {
  return `${formatMoney(min, currency)} – ${formatMoney(max, currency)}`
}

export function formatDate(iso: string): string {
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return dates.format(date)
}

export const projectTypeLabel: Record<ProjectType, string> = {
  feature: 'Feature film',
  commercial: 'Commercial',
  episodic: 'Episodic',
  game: 'Game cinematic',
  short: 'Short film',
}

export const availabilityLabel: Record<Availability, string> = {
  available: 'Available',
  limited: 'Limited availability',
  booked: 'Fully booked',
}

export const studioSizeLabel: Record<StudioSize, string> = {
  boutique: 'Boutique · 2–10',
  mid: 'Mid-size · 11–40',
  large: 'Large · 41+',
}

export const accountTypeLabel: Record<string, string> = {
  freelancer: 'Freelancer',
  team: 'Independent team',
  studio: 'VFX studio',
  production: 'Production company',
  admin: 'Administrator',
}
