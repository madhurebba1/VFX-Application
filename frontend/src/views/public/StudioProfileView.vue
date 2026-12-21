<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft } from '@lucide/vue'
import HireDialog from '@/components/forms/HireDialog.vue'
import ShowreelPlayer from '@/components/profile/ShowreelPlayer.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchStudioProfile } from '@/services/catalog'
import { fetchStudioMedia, publishedVideoId, type MediaItem } from '@/services/media'
import { studioSizeLabel } from '@/utils/format'

const route = useRoute()
const slug = computed(() => String(route.params.slug ?? ''))
const { data: studio, loading, error, load } = useAsyncData(() => fetchStudioProfile(slug.value), slug)
const contactOpen = ref(false)
const youtubeId = ref<string | null>(null)
const studioImages = ref<MediaItem[]>([])

watch(slug, async (value) => {
  youtubeId.value = null
  studioImages.value = []
  try {
    const items = await fetchStudioMedia(value)
    youtubeId.value = publishedVideoId(items)
    studioImages.value = items.filter((item) => item.url && (item.category === 'studio_logo' || item.category === 'cover_image' || item.category === 'portfolio_image'))
  } catch {
    youtubeId.value = null
  }
}, { immediate: true })
</script>

<template>
  <div>
    <div v-if="loading" class="mx-auto max-w-7xl px-4 py-10"><SkeletonCard /></div>
    <Container v-else-if="error" class="py-16">
      <EmptyState title="This studio could not be loaded" :text="error">
        <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="load">Try again</button>
      </EmptyState>
    </Container>
    <Container v-else-if="!studio" class="py-16">
      <EmptyState title="Studio not found" text="That facility is not in the preview directory.">
        <AppButton to="/studios">Explore Studios</AppButton>
      </EmptyState>
    </Container>
    <template v-else>
      <MediaFrame :src="studio.cover" :alt="`${studio.name} cover`" class="h-72 w-full md:h-96" />
      <Container class="py-10 md:py-14">
        <RouterLink to="/studios" class="inline-flex items-center gap-2 text-sm text-muted hover:text-foam">
          <ArrowLeft class="size-4" />
          All studios
        </RouterLink>
        <div class="mt-6 flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
          <div class="flex items-end gap-4">
            <span class="grid size-16 place-items-center rounded-2xl border border-line bg-ink text-lg font-semibold">{{ studio.mark }}</span>
            <div>
              <h1 class="text-3xl font-semibold tracking-tight md:text-4xl">{{ studio.name }}</h1>
              <p class="mt-1 text-sm text-muted">{{ studio.location }} · Founded {{ studio.founded }}</p>
            </div>
          </div>
          <AppButton type="button" @click="contactOpen = true">Contact Studio</AppButton>
        </div>
        <p class="mt-6 max-w-3xl text-lg leading-8 text-muted">{{ studio.description }}</p>
        <div class="mt-6 flex flex-wrap gap-2">
          <AppBadge v-for="item in studio.specializations" :key="item" tone="brand">{{ item }}</AppBadge>
          <AppBadge>{{ studioSizeLabel[studio.sizeCategory] }}</AppBadge>
        </div>

        <div class="mt-12 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_340px]">
          <div class="min-w-0 space-y-12">
            <section>
              <h2 class="text-2xl font-semibold">Studio</h2>
              <p class="mt-3 text-sm leading-7 text-muted">{{ studio.about }}</p>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Services</h2>
              <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                <li v-for="service in studio.services" :key="service" class="rounded-2xl border border-line bg-card px-4 py-3 text-sm">{{ service }}</li>
              </ul>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Team</h2>
              <ul class="mt-4 grid gap-3 sm:grid-cols-3">
                <li v-for="member in studio.team" :key="member.name" class="rounded-2xl border border-line bg-card p-4">
                  <p class="font-semibold">{{ member.name }}</p>
                  <p class="mt-1 text-sm text-muted">{{ member.role }}</p>
                </li>
              </ul>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Portfolio gallery</h2>
              <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <figure v-for="item in studio.portfolio" :key="item.id" class="overflow-hidden rounded-2xl border border-line bg-card">
                  <MediaFrame :src="item.image" :alt="item.title" class="aspect-video" />
                  <figcaption class="p-4">
                    <p class="text-xs text-ice">{{ item.category }}</p>
                    <h3 class="mt-1 font-semibold">{{ item.title }}</h3>
                    <p class="mt-2 text-sm leading-6 text-muted">{{ item.description }}</p>
                  </figcaption>
                </figure>
              </div>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Featured projects</h2>
              <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <article v-for="item in studio.featuredProjects" :key="item.title" class="overflow-hidden rounded-2xl border border-line bg-card">
                  <MediaFrame :src="item.image" :alt="item.title" class="aspect-video" />
                  <div class="p-4">
                    <p class="text-xs text-muted">{{ item.year }}</p>
                    <h3 class="mt-1 font-semibold">{{ item.title }}</h3>
                    <p class="mt-1 text-sm text-ice">{{ item.category }}</p>
                  </div>
                </article>
              </div>
            </section>
          </div>
          <aside class="lg:sticky lg:top-24">
            <h2 class="mb-4 text-2xl font-semibold">Showreel</h2>
            <ShowreelPlayer :poster="studio.showreelPoster" :title="studio.name" :youtube-id="youtubeId" />
            <div v-if="studioImages.length" class="mt-4 grid grid-cols-2 gap-3">
              <img v-for="image in studioImages" :key="image.id" :src="image.url || ''" :alt="image.title || studio.name" class="aspect-video rounded-xl object-cover" />
            </div>
            <p class="mt-4 text-sm text-muted">{{ studio.teamSize }} people on the floor.</p>
          </aside>
        </div>
      </Container>
      <HireDialog :open="contactOpen" :recipient="studio.name" @close="contactOpen = false" />
    </template>
  </div>
</template>
