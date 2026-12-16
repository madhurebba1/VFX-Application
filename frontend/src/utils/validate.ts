export function isEmail(value: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())
}

export function required(value: string, label: string): string {
  return value.trim() ? '' : `${label} is required.`
}

export function emailError(value: string): string {
  if (!value.trim()) return 'Email is required.'
  if (!isEmail(value)) return 'Enter a valid email address.'
  return ''
}

export function passwordError(value: string): string {
  if (!value) return 'Password is required.'
  if (value.length < 8) return 'Use at least 8 characters.'
  return ''
}

function readAmount(value: string | number): { blank: boolean; amount: number } {
  if (typeof value === 'number') return { blank: false, amount: value }
  const text = value.trim()
  if (!text) return { blank: true, amount: Number.NaN }
  return { blank: false, amount: Number(text) }
}

export function positiveNumber(value: string | number, label: string): string {
  const { blank, amount } = readAmount(value)
  if (blank) return `${label} is required.`
  if (!Number.isFinite(amount) || amount <= 0) return `${label} must be a positive number.`
  return ''
}

export function wholeNumber(value: string | number, label: string): string {
  const { blank, amount } = readAmount(value)
  if (blank) return `${label} is required.`
  if (!Number.isFinite(amount) || amount <= 0 || !Number.isInteger(amount)) {
    return `${label} must be a positive whole number.`
  }
  return ''
}

export function slugify(value: string): string {
  const slug = value
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
  return slug || 'project'
}

export function nameFromEmail(email: string): string {
  const local = email.split('@')[0] ?? 'Member'
  return local
    .replace(/[._-]+/g, ' ')
    .replace(/\b\w/g, (letter) => letter.toUpperCase())
}

export function splitList(value: string): string[] {
  return value
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean)
}

export function readStored<T>(key: string, fallback: T): T {
  if (typeof localStorage === 'undefined') return fallback
  try {
    const raw = localStorage.getItem(key)
    return raw ? (JSON.parse(raw) as T) : fallback
  } catch {
    return fallback
  }
}

export function readSession<T>(key: string, fallback: T): T {
  if (typeof sessionStorage === 'undefined') return fallback
  try {
    const raw = sessionStorage.getItem(key)
    return raw ? (JSON.parse(raw) as T) : fallback
  } catch {
    return fallback
  }
}
