<script setup lang="ts">
import ContactForm from '@/components/forms/ContactForm.vue'
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Desk"
      title="Contact Us"
      text="Ask about membership, a studio listing, or a production that wants to hire. This form is validated in the browser and accepted as a preview submission."
    />
    <Container class="grid gap-10 py-12 lg:grid-cols-[minmax(0,1fr)_320px] lg:py-16">
      <ContactForm />
      <aside class="space-y-4">
        <div class="rounded-2xl border border-line bg-card p-6">
          <h2 class="text-sm font-semibold uppercase tracking-[0.14em] text-muted">Studio</h2>
          <p class="mt-3 text-sm leading-6">Level 4, 18 Harbour Frame<br />Vancouver, BC</p>
          <a class="mt-4 block text-sm font-semibold text-ice" href="mailto:hello@rebbastudio.example">hello@rebbastudio.example</a>
        </div>
        <div class="rounded-2xl border border-line bg-panel p-6 text-sm leading-6 text-muted">
          The address and email are sample contact details for this product demonstration. Messages stay in the preview unless the Laravel API is configured.
        </div>
      </aside>
    </Container>
  </div>
</template>
