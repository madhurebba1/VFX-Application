<script setup lang="ts">
import { computed } from 'vue'
import TalentCard from '@/components/cards/TalentCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { useAsyncData } from '@/composables/useAsyncData'
import { fetchTalent } from '@/services/catalog'

const { data } = useAsyncData(fetchTalent)
const featured = computed(() => (data.value ?? []).slice(0, 4))
</script>

<template>
  <section class="bg-ink py-20 md:py-28">
    <Container>
      <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
        <SectionHeading eyebrow="Artists" title="Featured Talent" text="Compositors, FX TDs, character artists, and specialists with work ready to review." />
        <AppButton to="/talent" variant="secondary">Explore VFX Talent</AppButton>
      </div>
      <div class="mt-10 grid gap-5 md:grid-cols-2">
        <TalentCard v-for="person in featured" :key="person.id" :talent="person" />
      </div>
    </Container>
  </section>
</template>
