import { getOnce, http } from '@/services/http'

export interface DashboardStats {
  account_type: string
  profile_complete: boolean
  email_verified: boolean
  projects: { total: number; open: number; draft: number }
  proposals: { active: number; accepted: number; total: number }
  assignments: { active: number; total: number }
  deliverables: { pending: number }
  messages: { unread: number }
  notifications: { unread: number }
  payments: { total: number }
  recent_activity?: Array<{ id: string; type: string; data: Record<string, unknown>; created_at: string | null }>
}

export interface ProviderListing {
  id: number
  service_id: number
  title: string | null
  summary: string | null
  availability: string | null
  price_min: number | null
  price_max: number | null
  currency: string
  is_published: boolean
}

export interface PortfolioRecord {
  id: number
  title: string
  summary: string | null
  category_id: number | null
  is_published: boolean
}

export interface MemberRecord {
  id: number
  role: string
  user: { id: number; name: string; email: string }
}

export interface InvitationRecord {
  id: number
  email?: string
  token?: string
  role: string
  open?: boolean
  organization?: { id: number; name: string; slug: string; type?: string }
}

export interface ConversationRecord {
  id: number
  subject: string | null
  unread_count?: number
  participants?: Array<{ id: number; name: string }>
}

export interface MessageRecord {
  id: number
  body: string
  sender?: { id: number; name: string }
  created_at?: string
  attachment?: { name: string | null; mime: string | null; size: number | null } | null
}

export interface NotificationRecord {
  id: string
  type: string
  data: Record<string, unknown>
  read_at: string | null
  created_at: string | null
}

export interface PaymentRecord {
  id: number
  reference: string
  status: string
  amount_paise: number
  currency: string
  label: string | null
  assignment_id: number
}

export async function fetchDashboard(): Promise<DashboardStats> {
  const response = await http.get<{ data: DashboardStats }>('/api/v1/dashboard')
  return response.data.data
}

export async function fetchMyListings(): Promise<ProviderListing[]> {
  const response = await http.get<{ data: ProviderListing[] }>('/api/v1/provider-services', { params: { per_page: 50 } })
  return response.data.data
}

export async function saveListing(payload: Record<string, unknown>, id?: number): Promise<void> {
  if (id) await http.patch(`/api/v1/provider-services/${id}`, payload)
  else await http.post('/api/v1/provider-services', payload)
}

export async function deleteListing(id: number): Promise<void> {
  await http.delete(`/api/v1/provider-services/${id}`)
}

export async function fetchMyPortfolios(): Promise<PortfolioRecord[]> {
  const response = await http.get<{ data: PortfolioRecord[] }>('/api/v1/portfolios', { params: { per_page: 50 } })
  return response.data.data
}

export async function savePortfolio(payload: Record<string, unknown>, id?: number): Promise<void> {
  if (id) await http.patch(`/api/v1/portfolios/${id}`, payload)
  else await http.put('/api/v1/portfolios', payload)
}

export async function deletePortfolio(id: number): Promise<void> {
  await http.delete(`/api/v1/portfolios/${id}`)
}

export async function fetchMembers(organizationId: number): Promise<MemberRecord[]> {
  const response = await http.get<{ data: MemberRecord[] }>(`/api/v1/organizations/${organizationId}/members`)
  return response.data.data
}

export async function updateMemberRole(organizationId: number, memberId: number, role: string): Promise<void> {
  await http.patch(`/api/v1/organizations/${organizationId}/members/${memberId}`, { role })
}

export async function removeMember(organizationId: number, memberId: number): Promise<void> {
  await http.delete(`/api/v1/organizations/${organizationId}/members/${memberId}`)
}

export async function fetchOrgInvitations(organizationId: number): Promise<InvitationRecord[]> {
  const response = await http.get<{ data: InvitationRecord[] }>(`/api/v1/organizations/${organizationId}/invitations`)
  return response.data.data
}

export async function inviteMember(organizationId: number, email: string, role: string): Promise<void> {
  await http.post(`/api/v1/organizations/${organizationId}/invitations`, { email, role })
}

export async function revokeInvitation(organizationId: number, invitationId: number): Promise<void> {
  await http.delete(`/api/v1/organizations/${organizationId}/invitations/${invitationId}`)
}

export async function fetchMyInvitations(): Promise<InvitationRecord[]> {
  const response = await http.get<{ data: InvitationRecord[] }>('/api/v1/invitations')
  return response.data.data
}

export async function acceptInvitation(token: string): Promise<void> {
  await http.post(`/api/v1/invitations/${token}/accept`)
}

export async function declineInvitation(token: string): Promise<void> {
  await http.post(`/api/v1/invitations/${token}/decline`)
}

export async function fetchConversations(): Promise<ConversationRecord[]> {
  const response = await http.get<{ data: ConversationRecord[] }>('/api/v1/conversations', { params: { per_page: 50 } })
  return response.data.data
}

export async function fetchMessages(conversationId: number): Promise<MessageRecord[]> {
  const response = await http.get<{ data: MessageRecord[] }>(`/api/v1/conversations/${conversationId}/messages`, { params: { per_page: 100 } })
  return response.data.data
}

export async function sendMessage(conversationId: number, body: string, file?: File | null): Promise<void> {
  if (file) {
    const payload = new FormData()
    payload.append('body', body)
    payload.append('file', file)
    await http.post(`/api/v1/conversations/${conversationId}/messages`, payload)
    return
  }
  await http.post(`/api/v1/conversations/${conversationId}/messages`, { body })
}

export async function downloadMessageAttachment(messageId: number, filename: string): Promise<void> {
  const response = await http.get(`/api/v1/messages/${messageId}/attachment`, { responseType: 'blob' })
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

export async function downloadDeliverable(id: number, filename: string): Promise<void> {
  const response = await http.get(`/api/v1/deliverables/${id}/download`, { responseType: 'blob' })
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

export async function markConversationRead(conversationId: number): Promise<void> {
  await http.post(`/api/v1/conversations/${conversationId}/read`)
}

export async function openConversation(participantIds: number[], subject: string, projectId?: number): Promise<ConversationRecord> {
  const response = await http.post<{ data: ConversationRecord }>('/api/v1/conversations', {
    participant_ids: participantIds,
    subject,
    project_id: projectId,
  })
  return response.data.data
}

export async function fetchNotifications(): Promise<{ items: NotificationRecord[]; unread: number }> {
  const response = await http.get<{ data: NotificationRecord[]; meta?: { unread_count?: number } }>('/api/v1/notifications', { params: { per_page: 50 } })
  return { items: response.data.data, unread: response.data.meta?.unread_count ?? 0 }
}

export async function markNotificationRead(id: string): Promise<void> {
  await http.patch(`/api/v1/notifications/${id}`)
}

export async function markAllNotificationsRead(): Promise<void> {
  await http.post('/api/v1/notifications/read-all')
}

export async function fetchPayments(): Promise<PaymentRecord[]> {
  const response = await http.get<{ data: PaymentRecord[] }>('/api/v1/payments', { params: { per_page: 50 } })
  return response.data.data
}

export async function fetchMineProjects(): Promise<Array<{ id: number; slug: string; title: string; status: string }>> {
  const response = await http.get<{ data: Array<{ id: number; slug: string; title: string; status: string }> }>('/api/v1/projects', {
    params: { mine: 1, per_page: 50 },
  })
  return response.data.data
}

export async function fetchOwnedProject(slug: string): Promise<Record<string, unknown>> {
  const response = await http.get<{ data: Record<string, unknown> }>(`/api/v1/projects/${slug}`)
  return response.data.data
}

export async function updateOwnedProject(slug: string, payload: Record<string, unknown>): Promise<void> {
  await http.patch(`/api/v1/projects/${slug}`, payload)
}

export async function reopenProject(slug: string): Promise<void> {
  await http.post(`/api/v1/projects/${slug}/reopen`)
}

export async function publishExistingProject(slug: string): Promise<void> {
  await http.post(`/api/v1/projects/${slug}/publish`)
}

export async function closeProject(slug: string): Promise<void> {
  await http.post(`/api/v1/projects/${slug}/close`)
}

export async function fetchCatalogServices(): Promise<Array<{ id: number; name: string }>> {
  const response = await getOnce<{ data: Array<{ id: number; name: string }> }>('/api/v1/services', { params: { per_page: 50 } })
  return response.data.data
}

export async function fetchCategories(): Promise<Array<{ id: number; name: string }>> {
  const response = await getOnce<{ data: Array<{ id: number; name: string }> }>('/api/v1/categories', { params: { per_page: 50 } })
  return response.data.data
}
