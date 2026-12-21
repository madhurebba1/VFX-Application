import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import PublicLayout from '@/layouts/PublicLayout.vue'
import { useAuthStore } from '@/stores/auth'

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: PublicLayout,
    children: [
      { path: '', name: 'home', component: () => import('@/views/public/HomeView.vue') },
      { path: 'talent', name: 'talent', meta: { title: 'Explore Talent' }, component: () => import('@/views/public/TalentExploreView.vue') },
      { path: 'talent/:slug', name: 'talent-profile', meta: { title: 'Talent Profile' }, component: () => import('@/views/public/TalentProfileView.vue') },
      { path: 'studios', name: 'studios', meta: { title: 'Explore Studios' }, component: () => import('@/views/public/StudiosExploreView.vue') },
      { path: 'studios/:slug', name: 'studio-profile', meta: { title: 'Studio Profile' }, component: () => import('@/views/public/StudioProfileView.vue') },
      { path: 'projects', name: 'projects', meta: { title: 'Explore Projects' }, component: () => import('@/views/public/ProjectsExploreView.vue') },
      { path: 'projects/:slug', name: 'project-detail', meta: { title: 'Project Details' }, component: () => import('@/views/public/ProjectDetailView.vue') },
      { path: 'services', name: 'services', meta: { title: 'Services' }, component: () => import('@/views/public/ServicesView.vue') },
      { path: 'about', name: 'about', meta: { title: 'About Us' }, component: () => import('@/views/public/AboutView.vue') },
      { path: 'contact', name: 'contact', meta: { title: 'Contact Us' }, component: () => import('@/views/public/ContactView.vue') },
      { path: 'faq', name: 'faq', meta: { title: 'FAQ' }, component: () => import('@/views/public/FaqView.vue') },
      { path: 'privacy', name: 'privacy', meta: { title: 'Privacy Policy' }, component: () => import('@/views/public/PrivacyView.vue') },
      { path: 'terms', name: 'terms', meta: { title: 'Terms and Conditions' }, component: () => import('@/views/public/TermsView.vue') },
      { path: 'post-project', name: 'post-project', meta: { title: 'Post a Project' }, component: () => import('@/views/public/PostProjectView.vue') },
      { path: 'media', name: 'media', meta: { title: 'Add VFX Showreel' }, component: () => import('@/views/public/ShowreelSubmissionView.vue') },
      { path: 'settings', name: 'settings', meta: { title: 'Account Settings' }, component: () => import('@/views/public/AccountSettingsView.vue') },
      { path: 'login', name: 'login', meta: { title: 'Login' }, component: () => import('@/views/auth/LoginView.vue') },
      { path: 'register', name: 'register', meta: { title: 'Join RebbaStudio' }, component: () => import('@/views/auth/RegisterView.vue') },
      { path: 'forgot-password', name: 'forgot-password', meta: { title: 'Forgot Password' }, component: () => import('@/views/auth/ForgotPasswordView.vue') },
      { path: 'verify-email', name: 'verify-email', meta: { title: 'Email verification' }, component: () => import('@/views/auth/VerifyEmailView.vue') },
      { path: ':pathMatch(.*)*', name: 'not-found', meta: { title: 'Page not found' }, component: () => import('@/views/public/NotFoundView.vue') },
    ],
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to) {
    if (to.hash) return { el: to.hash, top: 88 }
    return { top: 0 }
  },
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.hydrate()
  if (to.name === 'media' || to.name === 'settings') {
    if (!auth.isSignedIn) return { name: 'login', query: { redirect: to.fullPath } }
    return true
  }
  if (to.name !== 'post-project') return true
  if (!auth.isSignedIn) return { name: 'login', query: { redirect: to.fullPath } }
  if (!auth.canHire) return { name: 'projects' }
  return true
})

router.afterEach((to) => {
  const title = typeof to.meta.title === 'string' ? to.meta.title : ''
  document.title = title ? `${title} · RebbaStudio` : 'RebbaStudio — Create Beyond Reality.'
})

export default router
