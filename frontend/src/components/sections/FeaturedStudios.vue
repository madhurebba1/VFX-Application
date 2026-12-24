<script setup lang="ts">
import { computed } from 'vue'
import { isDemoCatalog } from '@/data/demoCatalog'
import StudioCard from '@/components/cards/StudioCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchStudios } from '@/services/catalog'

const { data } = useAsyncData(fetchStudios)
const studios = computed(() => (data.value ?? []).slice(0, 3))
const showingDemo = computed(() => isDemoCatalog(studios.value))
</script>

<template>
  <section class="bg-panel py-20 md:py-28">
    <Container>
      <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
        <SectionHeading eyebrow="Facilities" title="Featured VFX Studios" text="From boutique commercial rooms to feature facilities with a defined floor." />
        <AppButton to="/studios" variant="secondary">Explore Studios</AppButton>
      </div>
      <p v-if="showingDemo" class="mt-5 rounded-xl border border-line bg-card px-4 py-3 text-xs text-muted">Illustrative demo content — sample profiles and work, not verified members or live opportunities.</p>
      <div class="mt-10 grid gap-5 lg:grid-cols-3">
        <StudioCard v-for="studio in studios" :key="studio.id" :studio="studio" />
      </div>
    </Container>
  </section>
</template>
