<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft, Star } from '@lucide/vue'
import HireDialog from '@/components/forms/HireDialog.vue'
import ShowreelPlayer from '@/components/profile/ShowreelPlayer.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import MediaFrame from '@/components/ui/MediaFrame.vue'
import SkeletonCard from '@/components/ui/SkeletonCard.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchTalentProfile } from '@/services/catalog'
import { fetchProviderMedia, publishedVideoId, type MediaItem } from '@/services/media'
import { availabilityLabel, formatDate } from '@/utils/format'

const route = useRoute()
const slug = computed(() => String(route.params.slug ?? ''))
const { data: person, loading, error, load } = useAsyncData(() => fetchTalentProfile(slug.value), slug)
const hireOpen = ref(false)
const youtubeId = ref<string | null>(null)
const profileImages = ref<MediaItem[]>([])

watch(slug, async (value) => {
  youtubeId.value = null
  profileImages.value = []
  try {
    const items = await fetchProviderMedia(value)
    youtubeId.value = publishedVideoId(items)
    profileImages.value = items.filter((item) => item.category === 'portfolio_image')
  } catch {
    youtubeId.value = null
  }
}, { immediate: true })
</script>

<template>
  <div>
    <div v-if="loading" class="mx-auto max-w-7xl px-4 py-10">
      <SkeletonCard />
    </div>
    <Container v-else-if="error" class="py-16">
      <EmptyState title="This profile could not be loaded" :text="error">
        <button type="button" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white" @click="load">Try again</button>
      </EmptyState>
    </Container>
    <Container v-else-if="!person" class="py-16">
      <EmptyState title="Artist not found" text="That profile is not in the talent directory.">
        <AppButton to="/talent">Explore Talent</AppButton>
      </EmptyState>
    </Container>
    <template v-else>
      <div class="relative">
        <MediaFrame :src="person.cover" :alt="`${person.name} cover`" class="h-64 w-full md:h-80" />
        <div class="absolute inset-0 bg-gradient-to-t from-ink via-ink/20 to-transparent" />
      </div>
      <Container class="relative -mt-16 pb-16">
        <RouterLink to="/talent" class="inline-flex items-center gap-2 text-sm text-muted hover:text-foam">
          <ArrowLeft class="size-4" />
          All talent
        </RouterLink>
        <div class="mt-4 flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
          <div class="flex items-end gap-4">
            <MediaFrame :src="person.avatar" :alt="person.name" class="size-28 rounded-2xl border border-line md:size-32" />
            <div>
              <h1 class="text-3xl font-semibold tracking-tight md:text-4xl">{{ person.name }}</h1>
              <p class="mt-1 text-ice">{{ person.title }}</p>
              <p class="mt-1 text-sm text-muted">{{ person.location }}</p>
            </div>
          </div>
          <AppButton type="button" @click="hireOpen = true">Contact / Hire</AppButton>
        </div>

        <dl class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div class="rounded-2xl border border-line bg-card px-4 py-3">
            <dt class="text-xs uppercase tracking-[0.14em] text-muted">Experience</dt>
            <dd class="mt-1 font-semibold">{{ person.experienceYears }} years</dd>
          </div>
          <div class="rounded-2xl border border-line bg-card px-4 py-3">
            <dt class="text-xs uppercase tracking-[0.14em] text-muted">Availability</dt>
            <dd class="mt-1 font-semibold">{{ availabilityLabel[person.availability] }}</dd>
          </div>
          <div class="rounded-2xl border border-line bg-card px-4 py-3">
            <dt class="text-xs uppercase tracking-[0.14em] text-muted">Rate</dt>
            <dd class="mt-1 font-semibold">{{ person.rate }}</dd>
          </div>
          <div class="rounded-2xl border border-line bg-card px-4 py-3">
            <dt class="text-xs uppercase tracking-[0.14em] text-muted">Reviews</dt>
            <dd class="mt-1 inline-flex items-center gap-1 font-semibold">
              <Star class="size-4 fill-ice text-ice" />
              {{ person.rating.toFixed(1) }} · {{ person.reviewCount }}
            </dd>
          </div>
        </dl>

        <div class="mt-10 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_340px]">
          <div class="min-w-0 space-y-12">
            <section>
              <h2 class="text-2xl font-semibold">About</h2>
              <p class="mt-3 max-w-3xl text-sm leading-7 text-muted">{{ person.bio }}</p>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Skills</h2>
              <ul class="mt-4 flex flex-wrap gap-2">
                <li v-for="skill in person.skills" :key="skill"><AppBadge>{{ skill }}</AppBadge></li>
              </ul>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Software expertise</h2>
              <ul class="mt-4 flex flex-wrap gap-2">
                <li v-for="tool in person.software" :key="tool"><AppBadge tone="brand">{{ tool }}</AppBadge></li>
              </ul>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Portfolio gallery</h2>
              <div v-if="profileImages.length" class="mt-4 grid gap-4 sm:grid-cols-2">
                <img v-for="image in profileImages" :key="image.id" :src="image.url || ''" :alt="image.title || person.name" class="aspect-video rounded-2xl object-cover" />
              </div>
              <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <figure v-for="item in person.portfolio" :key="item.id" class="overflow-hidden rounded-2xl border border-line bg-card">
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
              <h2 class="text-2xl font-semibold">Completed projects</h2>
              <p class="mt-2 text-sm text-muted">Completed project credits appear here when they are published on this profile.</p>
              <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <article v-for="credit in person.credits" :key="credit.id" class="overflow-hidden rounded-2xl border border-line bg-card">
                  <MediaFrame :src="credit.image" :alt="credit.title" class="aspect-video" />
                  <div class="p-4">
                    <h3 class="font-semibold">{{ credit.title }}</h3>
                    <p class="mt-1 text-sm text-muted">{{ credit.role }} · {{ credit.client }} · {{ credit.year }}</p>
                  </div>
                </article>
              </div>
            </section>
            <section>
              <h2 class="text-2xl font-semibold">Reviews</h2>
              <p class="mt-2 text-sm text-muted">Reviews appear here after a completed assignment is reviewed.</p>
              <div class="mt-4 space-y-4">
                <article v-for="review in person.reviews" :key="review.id" class="rounded-2xl border border-line bg-card p-5">
                  <div class="flex items-center justify-between gap-3">
                    <AppBadge>Review</AppBadge>
                    <span class="inline-flex items-center gap-1 text-sm"><Star class="size-3.5 fill-ice text-ice" /> {{ review.rating.toFixed(1) }}</span>
                  </div>
                  <p class="mt-3 text-sm leading-7">“{{ review.quote }}”</p>
                  <p class="mt-3 text-sm text-muted">{{ review.author }}, {{ review.role }} · {{ review.organization }} · {{ formatDate(review.date) }}</p>
                </article>
              </div>
            </section>
          </div>
          <aside class="lg:sticky lg:top-24">
            <h2 class="mb-4 text-2xl font-semibold">Showreel</h2>
            <ShowreelPlayer :poster="person.showreelPoster" :title="person.name" :youtube-id="youtubeId" />
          </aside>
        </div>
      </Container>
      <HireDialog :open="hireOpen" :recipient="person.name" @close="hireOpen = false" />
    </template>
  </div>
</template>
