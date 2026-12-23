import axios, { type AxiosRequestConfig, type AxiosResponse } from 'axios'

const TOKEN_KEY = 'rebbastudio.token'

export const http = axios.create({
  baseURL: (import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, ''),
  headers: {
    Accept: 'application/json',
  },
})

http.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY) ?? sessionStorage.getItem(TOKEN_KEY)
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

const inflightGets = new Map<string, Promise<AxiosResponse>>()

export function getOnce<T>(url: string, config?: AxiosRequestConfig): Promise<AxiosResponse<T>> {
  const key = `${readToken() ?? ''} ${url} ${JSON.stringify(config?.params ?? null)}`
  const existing = inflightGets.get(key) as Promise<AxiosResponse<T>> | undefined
  if (existing) return existing
  const pending = http.get<T>(url, config).finally(() => {
    if (inflightGets.get(key) === pending) inflightGets.delete(key)
  })
  inflightGets.set(key, pending as Promise<AxiosResponse>)
  return pending
}

export function readToken(): string | null {
  return localStorage.getItem(TOKEN_KEY) ?? sessionStorage.getItem(TOKEN_KEY)
}

export function storeToken(token: string, remember: boolean) {
  if (remember) {
    localStorage.setItem(TOKEN_KEY, token)
    sessionStorage.removeItem(TOKEN_KEY)
    return
  }
  sessionStorage.setItem(TOKEN_KEY, token)
  localStorage.removeItem(TOKEN_KEY)
}

export function clearToken() {
  localStorage.removeItem(TOKEN_KEY)
  sessionStorage.removeItem(TOKEN_KEY)
}

export function apiStatus(cause: unknown): number | undefined {
  return axios.isAxiosError(cause) ? cause.response?.status : undefined
}

export function apiError(cause: unknown): string {
  if (axios.isAxiosError(cause)) {
    const data = cause.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined
    const first = data?.errors ? Object.values(data.errors).find((items) => items.length > 0)?.[0] : undefined
    if (first) return first
    if (data?.message) return data.message
    if (cause.response?.status === 401) return 'Sign in to continue.'
    if (cause.response?.status === 403) return 'Your account cannot perform this action.'
  }
  return cause instanceof Error ? cause.message : 'The request could not be completed.'
}

export function apiFieldErrors(cause: unknown): Record<string, string> {
  if (!axios.isAxiosError(cause)) return {}
  const errors = (cause.response?.data as { errors?: Record<string, string[]> } | undefined)?.errors
  if (!errors) return {}
  return Object.fromEntries(
    Object.entries(errors).map(([key, messages]) => [key, messages[0] ?? '']),
  )
}
