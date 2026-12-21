import { getOnce, http } from '@/services/http'

export interface MediaItem {
  id: number
  source_type: string | null
  category: string | null
  title: string | null
  description: string | null
  vfx_category: string | null
  external_video_id: string | null
  review_status: string | null
  visibility: string | null
  review_feedback: string | null
  url: string | null
  publication: { video_id: string; channel_id: string; status: string } | null
}

interface Envelope<T> {
  data: T
  message: string | null
}

export async function fetchMyMedia(): Promise<MediaItem[]> {
  const response = await getOnce<Envelope<MediaItem[]>>('/api/v1/media/my')
  return response.data.data
}

export async function fetchProviderMedia(slug: string): Promise<MediaItem[]> {
  const response = await getOnce<Envelope<MediaItem[]>>(`/api/v1/providers/${slug}/media`)
  return response.data.data
}

export async function fetchStudioMedia(slug: string): Promise<MediaItem[]> {
  const response = await getOnce<Envelope<MediaItem[]>>(`/api/v1/studios/${slug}/media`)
  return response.data.data
}

export async function submitYoutubeLink(payload: { youtube_url: string; title?: string; vfx_category?: string }): Promise<MediaItem> {
  const response = await http.post<Envelope<MediaItem>>('/api/v1/media', {
    source_type: 'external_youtube',
    ...payload,
  })
  return response.data.data
}

export async function submitRebbaVideo(form: FormData, onProgress: (percent: number) => void): Promise<MediaItem> {
  form.set('source_type', 'rebba_youtube')
  const response = await http.post<Envelope<MediaItem>>('/api/v1/media', form, {
    onUploadProgress(event) {
      if (!event.total) return
      onProgress(Math.round((event.loaded / event.total) * 100))
    },
  })
  return response.data.data
}

export async function updateYoutubeLink(id: number, youtubeUrl: string): Promise<MediaItem> {
  const response = await http.put<Envelope<MediaItem>>(`/api/v1/media/${id}`, { youtube_url: youtubeUrl })
  return response.data.data
}

export async function removeMedia(id: number): Promise<void> {
  await http.delete(`/api/v1/media/${id}`)
}

export function publishedVideoId(items: MediaItem[]): string | null {
  const video = items.find((item) => item.external_video_id && (item.review_status === 'published' || (item.source_type === 'external_youtube' && item.review_status === 'approved')))
  return video?.external_video_id ?? null
}
