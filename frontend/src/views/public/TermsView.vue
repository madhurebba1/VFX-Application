<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Sample terms"
      title="Terms and Conditions"
      text="Demonstration terms for the RebbaStudio interface. They describe the intended marketplace and are not a binding production agreement."
    />
    <Container class="prose-legal max-w-3xl py-12 md:py-16">
      <h2>The service</h2>
      <p>RebbaStudio provides a marketplace where organizations publish VFX projects and where freelancers, teams, and studios offer visual effects services. This website demonstrates that experience.</p>
      <h2>Accounts</h2>
      <p>Registration in the preview creates a local profile only. It does not open a billed account, verify a studio, or grant access to client materials.</p>
      <h2>Projects and proposals</h2>
      <p>Listings and proposals in this preview are sample or browser-local data. Submitting a proposal does not create a contract, start work, or reserve a budget.</p>
      <h2>Work and delivery</h2>
      <p>A future production agreement between a hiring organization and a provider would cover scope, schedule, credits, and delivery. RebbaStudio’s role is to introduce the parties and hold the brief, not to employ the artist.</p>
      <h2>NDA materials</h2>
      <p>Listings may say an NDA is required. The preview does not exchange confidential plates or legal documents. Attachment buttons show a file preview only.</p>
      <h2>Acceptable use</h2>
      <p>The marketplace is for visual effects production. It is not a place for unrelated services, misleading credits, or material you do not have the right to show.</p>
      <h2>Changes</h2>
      <p>These sample terms will be replaced by counsel-reviewed terms before a public launch.</p>
    </Container>
  </div>
</template>
