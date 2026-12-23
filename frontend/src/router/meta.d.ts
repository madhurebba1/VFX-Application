export {}

declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    requiresAuth?: boolean
    provide?: boolean
    hire?: boolean
    organization?: boolean
  }
}
