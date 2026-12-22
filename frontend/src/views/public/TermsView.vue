<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Terms"
      title="Terms and Conditions"
      text="These terms describe how the current RebbaStudio marketplace is intended to be used. They are not a counsel-reviewed production agreement."
    />
    <Container class="prose-legal max-w-3xl py-12 md:py-16">
      <h2>The service</h2>
      <p>RebbaStudio provides a marketplace where organizations publish VFX projects and where freelancers, teams, and studios offer visual effects services.</p>
      <h2>Accounts</h2>
      <p>Registration creates an account on the RebbaStudio API. Email verification is required before posting a project, sending a proposal, or using other protected marketplace actions. Registration does not by itself verify a studio or grant access to another organization's materials.</p>
      <h2>Projects and proposals</h2>
      <p>Listings and proposals are stored by the API. Submitting a proposal does not create a contract, start work, or reserve a budget.</p>
      <h2>Work and delivery</h2>
      <p>A separate agreement between a hiring organization and a provider would cover scope, schedule, credits, and delivery. RebbaStudio’s role is to introduce the parties and hold the brief, not to employ the artist.</p>
      <h2>NDA materials</h2>
      <p>Listings may say an NDA is required. Private project attachments are limited to authorized accounts. This page does not replace a signed NDA or legal review of confidential plates.</p>
      <h2>Acceptable use</h2>
      <p>The marketplace is for visual effects production. It is not a place for unrelated services, misleading credits, or material you do not have the right to show.</p>
      <h2>Changes</h2>
      <p>These terms should be replaced with counsel-reviewed terms before a public launch.</p>
    </Container>
  </div>
</template>
