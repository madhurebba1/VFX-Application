<script setup lang="ts">
import CategoryCard from '@/components/cards/CategoryCard.vue'
import Container from '@/components/ui/Container.vue'
import SectionHeading from '@/components/ui/SectionHeading.vue'
import { categories } from '@/data/categories'
</script>

<template>
  <section id="categories" class="bg-ink py-20 md:py-28">
    <Container>
      <SectionHeading eyebrow="Pipeline" title="VFX Categories" text="Every discipline on the marketplace belongs to visual effects production." />
      <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <CategoryCard v-for="category in categories" :key="category.slug" :category="category" />
      </div>
    </Container>
  </section>
</template>
