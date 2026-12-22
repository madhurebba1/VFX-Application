<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Privacy"
      title="Privacy Policy"
      text="This page describes the account and marketplace data the current RebbaStudio application handles. It is an operational description, not a counsel-reviewed legal policy."
    />
    <Container class="prose-legal max-w-3xl py-12 md:py-16">
      <h2>Who this describes</h2>
      <p>RebbaStudio is a visual effects marketplace. The application stores account details, project briefs, proposals, and related marketplace records so productions and providers can work together.</p>
      <h2>What the application stores</h2>
      <p>The browser keeps a signed-in session token and a cached profile. Passwords are sent to the API for account checks and are not stored in the browser. Account, project, proposal, and message records are stored by the API.</p>
      <h2>Information the service collects</h2>
      <p>Account name, email, account type, capabilities, profile media, project listings, proposals, and support messages. Showreel files and links are stored for review before public display. Payment details are not collected by this application.</p>
      <h2>How it is used</h2>
      <p>To operate accounts, show portfolios, deliver proposals to the hiring organization, and keep project communication attached to a listing. The application is not built to sell profile data as a marketing list.</p>
      <h2>Media</h2>
      <p>Profile images and project files are uploaded through the API. Public images can be shown on profiles. Private project files stay limited to people authorized for that project. Object storage, Bunny Stream, and LiveKit are used only when those services are configured for the deployment.</p>
      <h2>Contact</h2>
      <p>Privacy questions can be sent through the contact form. The address and mailbox shown on the contact page remain placeholders until a production contact is published.</p>
    </Container>
  </div>
</template>
