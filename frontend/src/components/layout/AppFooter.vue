<script setup lang="ts">
import { RouterLink } from 'vue-router'
import SiteMark from '@/components/layout/SiteMark.vue'
import Container from '@/components/ui/Container.vue'
import { categories } from '@/data/categories'
import { socialLinks } from '@/data/content'
import { footerCompany, footerExplore } from '@/data/navigation'
</script>

<template>
  <footer class="border-t border-line bg-panel">
    <Container class="grid gap-10 py-14 md:grid-cols-2 lg:grid-cols-12">
      <div class="lg:col-span-4">
        <SiteMark />
        <p class="mt-4 text-sm font-medium text-foam">Create Beyond Reality.</p>
        <p class="mt-3 max-w-sm text-sm leading-6 text-muted">
          A marketplace for visual effects talent, studios, and the productions that hire them.
        </p>
      </div>
      <div class="lg:col-span-2">
        <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Explore</h2>
        <ul class="mt-4 space-y-2">
          <li v-for="item in footerExplore" :key="item.to">
            <RouterLink :to="item.to" class="text-sm text-foam hover:text-ice">{{ item.label }}</RouterLink>
          </li>
        </ul>
      </div>
      <div class="lg:col-span-3">
        <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">VFX Categories</h2>
        <ul class="mt-4 grid grid-cols-1 gap-2">
          <li v-for="category in categories" :key="category.slug">
            <RouterLink :to="{ path: '/projects', query: { category: category.name } }" class="text-sm text-foam hover:text-ice">
              {{ category.name }}
            </RouterLink>
          </li>
        </ul>
      </div>
      <div class="lg:col-span-3">
        <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-muted">Company</h2>
        <ul class="mt-4 space-y-2">
          <li v-for="item in footerCompany" :key="item.to">
            <RouterLink :to="item.to" class="text-sm text-foam hover:text-ice">{{ item.label }}</RouterLink>
          </li>
        </ul>
        <h2 class="mt-8 text-xs font-semibold uppercase tracking-[0.16em] text-muted">Social</h2>
        <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-2">
          <li v-for="link in socialLinks" :key="link.label">
            <a :href="link.href" class="text-sm text-foam hover:text-ice" target="_blank" rel="noopener noreferrer">{{ link.label }}</a>
          </li>
        </ul>
      </div>
    </Container>
    <div class="border-t border-line">
      <Container class="flex flex-col gap-2 py-5 text-xs text-muted sm:flex-row sm:items-center sm:justify-between">
        <p>© {{ new Date().getFullYear() }} RebbaStudio. Create Beyond Reality.</p>
        <p>VFX marketplace for talent, studios, and productions.</p>
      </Container>
    </div>
  </footer>
</template>
