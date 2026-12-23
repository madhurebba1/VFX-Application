import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import PublicLayout from '@/layouts/PublicLayout.vue'
import DashboardLayout from '@/layouts/DashboardLayout.vue'
import { useAuthStore } from '@/stores/auth'

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: PublicLayout,
    children: [
      { path: '', name: 'home', component: () => import('@/views/public/HomeView.vue') },
      { path: 'talent', name: 'talent', meta: { title: 'Explore Talent' }, component: () => import('@/views/public/TalentExploreView.vue') },
      { path: 'talent/:slug', name: 'talent-profile', meta: { title: 'Talent Profile' }, component: () => import('@/views/public/TalentProfileView.vue') },
      { path: 'teams', name: 'teams', meta: { title: 'Explore Teams' }, component: () => import('@/views/public/TeamsExploreView.vue') },
      { path: 'teams/:slug', name: 'team-profile', meta: { title: 'Team Profile' }, component: () => import('@/views/public/TeamProfileView.vue') },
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
      { path: 'reset-password', name: 'reset-password', meta: { title: 'Reset Password' }, component: () => import('@/views/auth/ResetPasswordView.vue') },
      { path: 'verify-email', name: 'verify-email', meta: { title: 'Email verification' }, component: () => import('@/views/auth/VerifyEmailView.vue') },
      { path: ':pathMatch(.*)*', name: 'not-found', meta: { title: 'Page not found' }, component: () => import('@/views/public/NotFoundView.vue') },
    ],
  },
  {
    path: '/dashboard',
    component: DashboardLayout,
    meta: { requiresAuth: true },
    children: [
      { path: '', name: 'dashboard', meta: { title: 'Dashboard' }, component: () => import('@/views/dashboard/OverviewView.vue') },
      { path: 'profile', name: 'dashboard-profile', meta: { title: 'Profile' }, component: () => import('@/views/dashboard/ProfileManageView.vue') },
      { path: 'my-projects/:slug/edit', name: 'dashboard-project-edit', meta: { title: 'Edit Project', hire: true }, component: () => import('@/views/dashboard/ProjectEditView.vue') },
      { path: 'settings', name: 'dashboard-settings', meta: { title: 'Settings' }, component: () => import('@/views/public/AccountSettingsView.vue') },
      { path: 'services', name: 'dashboard-services', meta: { title: 'Services', provide: true }, component: () => import('@/views/dashboard/ServicesManageView.vue') },
      { path: 'portfolio', name: 'dashboard-portfolio', meta: { title: 'Portfolio', provide: true }, component: () => import('@/views/dashboard/PortfolioManageView.vue') },
      { path: 'showreels', name: 'dashboard-showreels', meta: { title: 'Showreels' }, component: () => import('@/views/public/ShowreelSubmissionView.vue') },
      { path: 'projects', name: 'dashboard-projects', meta: { title: 'Explore Projects' }, component: () => import('@/views/public/ProjectsExploreView.vue') },
      { path: 'my-projects', name: 'dashboard-my-projects', meta: { title: 'My Projects', hire: true }, component: () => import('@/views/dashboard/ProjectsManageView.vue') },
      { path: 'talent', name: 'dashboard-talent', meta: { title: 'Browse Talent', hire: true }, component: () => import('@/views/public/TalentExploreView.vue') },
      { path: 'teams', name: 'dashboard-teams', meta: { title: 'Browse Teams', hire: true }, component: () => import('@/views/public/TeamsExploreView.vue') },
      { path: 'studios', name: 'dashboard-studios', meta: { title: 'Browse Studios', hire: true }, component: () => import('@/views/public/StudiosExploreView.vue') },
      { path: 'proposals', name: 'dashboard-proposals', meta: { title: 'Proposals' }, component: () => import('@/views/dashboard/ProposalsView.vue') },
      { path: 'assignments', name: 'dashboard-assignments', meta: { title: 'Assignments' }, component: () => import('@/views/dashboard/AssignmentsView.vue') },
      { path: 'deliverables', name: 'dashboard-deliverables', meta: { title: 'Deliverables' }, component: () => import('@/views/dashboard/DeliverablesView.vue') },
      { path: 'production', name: 'dashboard-production', meta: { title: 'Production' }, component: () => import('@/views/dashboard/AssignmentsView.vue') },
      { path: 'messages', name: 'dashboard-messages', meta: { title: 'Messages' }, component: () => import('@/views/dashboard/MessagesView.vue') },
      { path: 'notifications', name: 'dashboard-notifications', meta: { title: 'Notifications' }, component: () => import('@/views/dashboard/NotificationsView.vue') },
      { path: 'members', name: 'dashboard-members', meta: { title: 'Members', organization: true }, component: () => import('@/views/dashboard/MembersView.vue') },
      { path: 'invitations', name: 'dashboard-invitations', meta: { title: 'Invitations' }, component: () => import('@/views/dashboard/InvitationsView.vue') },
      { path: 'verification', name: 'dashboard-verification', meta: { title: 'Verification' }, component: () => import('@/views/dashboard/VerificationView.vue') },
      { path: 'payments', name: 'dashboard-payments', meta: { title: 'Payments' }, component: () => import('@/views/dashboard/PaymentsView.vue') },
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
  if (to.matched.some((record) => record.meta.requiresAuth) && !auth.isSignedIn) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.meta.provide && !auth.canProvide) return { name: 'dashboard' }
  if (to.meta.hire && !auth.canHire) return { name: 'dashboard' }
  if (to.meta.organization && !auth.user?.organizationId) return { name: 'dashboard' }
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
