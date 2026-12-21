<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import { categories } from '@/data/categories'
import { apiError } from '@/services/http'
import {
  fetchMyMedia,
  removeMedia,
  submitRebbaVideo,
  submitYoutubeLink,
  updateYoutubeLink,
  type MediaItem,
} from '@/services/media'

const option = ref<'youtube' | 'rebba'>('youtube')
const youtubeUrl = ref('')
const youtubeTitle = ref('')
const file = ref<File | null>(null)
const title = ref('')
const description = ref('')
const vfxCategory = ref(categories[0]?.slug ?? '')
const copyright = ref(false)
const permission = ref(false)
const nda = ref(false)
const progress = ref(0)
const submitting = ref(false)
const error = ref('')
const status = ref('')
const items = ref<MediaItem[]>([])
const editingId = ref<number | null>(null)

const dirty = computed(() => {
  if (option.value === 'youtube') return youtubeUrl.value.trim() !== '' || youtubeTitle.value.trim() !== ''
  return file.value !== null || title.value.trim() !== '' || description.value.trim() !== ''
})

function choose(next: 'youtube' | 'rebba') {
  if (next === option.value) return
  if (dirty.value && !window.confirm('Switching options will keep the other form, but the current fields stay hidden until you switch back. Continue?')) {
    return
  }
  option.value = next
  error.value = ''
}

function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  file.value = input.files?.[0] ?? null
}

async function load() {
  try {
    items.value = await fetchMyMedia()
  } catch (err) {
    error.value = apiError(err)
  }
}

async function submit() {
  if (submitting.value) return
  error.value = ''
  status.value = ''
  submitting.value = true
  progress.value = 0
  try {
    if (option.value === 'youtube') {
      if (!youtubeUrl.value.trim()) {
        error.value = 'Enter a YouTube video URL.'
        return
      }
      if (editingId.value) {
        await updateYoutubeLink(editingId.value, youtubeUrl.value.trim())
        status.value = 'YouTube link updated and sent back for review.'
        editingId.value = null
      } else {
        await submitYoutubeLink({ youtube_url: youtubeUrl.value.trim(), title: youtubeTitle.value.trim() || undefined })
        status.value = 'YouTube link submitted for admin review. It is not public yet.'
      }
      youtubeUrl.value = ''
      youtubeTitle.value = ''
    } else {
      if (!file.value || !title.value.trim() || !vfxCategory.value) {
        error.value = 'Add a video file, title, and VFX category.'
        return
      }
      if (!copyright.value || !permission.value || !nda.value) {
        error.value = 'Confirm copyright, publication permission, and NDA confidentiality.'
        return
      }
      const form = new FormData()
      form.set('file', file.value)
      form.set('title', title.value.trim())
      form.set('description', description.value.trim())
      form.set('vfx_category', vfxCategory.value)
      form.set('category', 'showreel')
      form.set('copyright_ownership', '1')
      form.set('permission_to_publish', '1')
      form.set('nda_confidentiality', '1')
      await submitRebbaVideo(form, (percent) => {
        progress.value = percent
      })
      status.value = 'Video submitted. Status: pending review.'
      file.value = null
      title.value = ''
      description.value = ''
      copyright.value = false
      permission.value = false
      nda.value = false
    }
    await load()
  } catch (err) {
    error.value = apiError(err)
  } finally {
    submitting.value = false
  }
}

async function remove(item: MediaItem) {
  error.value = ''
  try {
    await removeMedia(item.id)
    status.value = item.review_status === 'published' ? 'Removal requested.' : 'Submission removed.'
    await load()
  } catch (err) {
    error.value = apiError(err)
  }
}

function edit(item: MediaItem) {
  option.value = 'youtube'
  editingId.value = item.id
  youtubeUrl.value = item.external_video_id ? `https://www.youtube.com/watch?v=${item.external_video_id}` : ''
  youtubeTitle.value = item.title ?? ''
}

onMounted(() => {
  void load()
})
</script>

<template>
  <Container class="py-10">
    <h1 class="text-3xl font-semibold text-foam">Add VFX Showreel / Demo Video</h1>
    <p class="mt-3 max-w-2xl text-muted">Choose how you want to share your VFX work with clients.</p>

    <div class="mt-8 grid gap-4 lg:grid-cols-2">
      <button
        type="button"
        class="rounded-2xl border p-5 text-left"
        :class="option === 'youtube' ? 'border-brand bg-card' : 'border-line bg-panel'"
        @click="choose('youtube')"
      >
        <p class="text-sm font-semibold text-ice">Option 1 — Use my YouTube video</p>
        <p class="mt-2 text-lg font-semibold">Use my YouTube video</p>
        <p class="mt-2 text-sm leading-6 text-muted">Use an existing video from your personal or studio YouTube channel.</p>
      </button>
      <button
        type="button"
        class="rounded-2xl border p-5 text-left"
        :class="option === 'rebba' ? 'border-brand bg-card' : 'border-line bg-panel'"
        @click="choose('rebba')"
      >
        <p class="text-sm font-semibold text-ice">Option 2 — Upload to RebbaStudio YouTube</p>
        <p class="mt-2 text-lg font-semibold">Upload to RebbaStudio YouTube</p>
        <p class="mt-2 text-sm leading-6 text-muted">Submit your video for admin review and publication on the official RebbaStudio channel.</p>
      </button>
    </div>

    <form class="mt-6 rounded-2xl border border-line bg-card p-5" @submit.prevent="submit">
      <div v-if="option === 'youtube'" class="space-y-4">
        <label class="block text-sm">
          YouTube URL
          <input v-model="youtubeUrl" type="url" placeholder="https://www.youtube.com/watch?v=VIDEO_ID" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" />
        </label>
        <label class="block text-sm">
          Title
          <input v-model="youtubeTitle" type="text" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" />
        </label>
      </div>
      <div v-else class="space-y-4">
        <label class="block text-sm">
          Video file
          <input type="file" accept="video/mp4,video/quicktime" class="mt-2 block w-full text-sm" @change="onFile" />
        </label>
        <label class="block text-sm">
          Title
          <input v-model="title" type="text" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3" />
        </label>
        <label class="block text-sm">
          Description
          <textarea v-model="description" rows="4" class="mt-2 w-full rounded-xl border border-line bg-panel px-3 py-2" />
        </label>
        <label class="block text-sm">
          VFX category
          <select v-model="vfxCategory" class="mt-2 h-11 w-full rounded-xl border border-line bg-panel px-3">
            <option v-for="category in categories" :key="category.slug" :value="category.slug">{{ category.name }}</option>
          </select>
        </label>
        <label class="flex items-start gap-2 text-sm"><input v-model="copyright" type="checkbox" class="mt-1" /> I own the copyright or have permission to publish this video.</label>
        <label class="flex items-start gap-2 text-sm"><input v-model="permission" type="checkbox" class="mt-1" /> I give RebbaStudio permission to publish this video on the official channel.</label>
        <label class="flex items-start gap-2 text-sm"><input v-model="nda" type="checkbox" class="mt-1" /> This video does not violate an NDA or client confidentiality.</label>
        <div v-if="progress > 0" class="h-2 overflow-hidden rounded-full bg-panel">
          <div class="h-full bg-brand" :style="{ width: `${progress}%` }" />
        </div>
      </div>

      <p v-if="error" class="mt-4 text-sm text-red-300">{{ error }}</p>
      <p v-if="status" class="mt-4 text-sm text-ice">{{ status }}</p>
      <AppButton class="mt-5" type="submit" :disabled="submitting">{{ submitting ? 'Submitting…' : 'Submit' }}</AppButton>
    </form>

    <section class="mt-10">
      <h2 class="text-xl font-semibold">Your submissions</h2>
      <p v-if="items.length === 0" class="mt-3 text-sm text-muted">No showreel submissions yet.</p>
      <article v-for="item in items.filter((entry) => entry.source_type === 'external_youtube' || entry.source_type === 'rebba_youtube')" :key="item.id" class="mt-4 rounded-2xl border border-line bg-panel p-4">
        <p class="font-medium">{{ item.title || 'Untitled video' }}</p>
        <p class="mt-1 text-sm text-muted">{{ item.source_type }} · {{ item.review_status }}</p>
        <p v-if="item.review_feedback" class="mt-2 text-sm text-red-300">{{ item.review_feedback }}</p>
        <div v-if="item.external_video_id && (item.review_status === 'published' || (item.source_type === 'external_youtube' && item.review_status === 'approved'))" class="mt-3 aspect-video overflow-hidden rounded-xl">
          <iframe class="h-full w-full" :src="`https://www.youtube.com/embed/${item.external_video_id}`" title="Published showreel" allowfullscreen />
        </div>
        <div class="mt-3 flex gap-3">
          <button v-if="item.source_type === 'external_youtube'" type="button" class="text-sm text-ice" @click="edit(item)">Update link</button>
          <button type="button" class="text-sm text-muted" @click="remove(item)">Remove</button>
        </div>
      </article>
    </section>
  </Container>
</template>
