export function matchesQuery(query: string, parts: Array<string | string[]>): boolean {
  const needle = query.trim().toLowerCase()
  if (!needle) return true
  return parts.flat().join(' ').toLowerCase().includes(needle)
}

export function relevanceRank(query: string, primary: string, extra: string): number {
  const needle = query.trim().toLowerCase()
  if (!needle) return 0
  const title = primary.toLowerCase()
  const body = extra.toLowerCase()
  if (title.startsWith(needle)) return 0
  if (title.includes(needle)) return 1
  if (body.includes(needle)) return 2
  return 3
}

export function budgetBand(min: number, max: number): string {
  const mid = (min + max) / 2
  if (mid < 15000) return 'under15'
  if (mid < 40000) return 'mid'
  if (mid < 100000) return 'high'
  return 'major'
}

export function deadlineBand(iso: string): '30' | '90' | 'later' {
  const days = (new Date(iso).getTime() - Date.now()) / 86_400_000
  if (days <= 30) return '30'
  if (days <= 90) return '90'
  return 'later'
}

export function inExperience(years: number, bucket: string): boolean {
  if (bucket === 'all') return true
  if (bucket === 'lt4') return years < 4
  if (bucket === 'y4_7') return years >= 4 && years <= 7
  if (bucket === 'y8_12') return years >= 8 && years <= 12
  return years >= 13
}
