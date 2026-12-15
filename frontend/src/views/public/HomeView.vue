<script setup lang="ts">
import BenefitsSection from '@/components/sections/BenefitsSection.vue'
import CategoryGrid from '@/components/sections/CategoryGrid.vue'
import FeaturedProjects from '@/components/sections/FeaturedProjects.vue'
import FeaturedStudios from '@/components/sections/FeaturedStudios.vue'
import FeaturedTalent from '@/components/sections/FeaturedTalent.vue'
import FinalCta from '@/components/sections/FinalCta.vue'
import HeroSection from '@/components/sections/HeroSection.vue'
import HowItWorks from '@/components/sections/HowItWorks.vue'
import IntroSection from '@/components/sections/IntroSection.vue'
import TestimonialsSection from '@/components/sections/TestimonialsSection.vue'
</script>

<template>
  <div>
    <HeroSection />
    <IntroSection />
    <FeaturedProjects />
    <FeaturedTalent />
    <FeaturedStudios />
    <CategoryGrid />
    <HowItWorks />
    <BenefitsSection />
    <TestimonialsSection />
    <FinalCta />
  </div>
</template>
