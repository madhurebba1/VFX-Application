<script setup lang="ts">
import { ref } from 'vue'
import { ChevronDown } from '@lucide/vue'
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { faq } from '@/data/content'

const open = ref(faq[0]?.question ?? '')

function toggle(question: string) {
  open.value = open.value === question ? '' : question
}
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Questions"
      title="FAQ"
      text="How the marketplace works, and which services still depend on deployment configuration."
    />
    <Container class="max-w-3xl py-12 md:py-16">
      <div class="divide-y divide-line rounded-2xl border border-line bg-card">
        <div v-for="(item, index) in faq" :key="item.question">
          <button
            type="button"
            class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left"
            :aria-expanded="open === item.question"
            :aria-controls="`faq-panel-${index}`"
            :id="`faq-button-${index}`"
            @click="toggle(item.question)"
          >
            <span class="font-semibold">{{ item.question }}</span>
            <ChevronDown class="size-4 shrink-0 text-muted transition" :class="open === item.question ? 'rotate-180' : ''" aria-hidden="true" />
          </button>
          <p
            v-if="open === item.question"
            :id="`faq-panel-${index}`"
            role="region"
            :aria-labelledby="`faq-button-${index}`"
            class="px-5 pb-5 text-sm leading-7 text-muted"
          >{{ item.answer }}</p>
        </div>
      </div>
    </Container>
  </div>
</template>
