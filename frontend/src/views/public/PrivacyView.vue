<script setup lang="ts">
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="Sample policy"
      title="Privacy Policy"
      text="This is demonstration copy for the RebbaStudio preview. It is not a live privacy policy and should be replaced before any production launch."
    />
    <Container class="prose-legal max-w-3xl py-12 md:py-16">
      <h2>Who this describes</h2>
      <p>RebbaStudio is a visual effects marketplace. A future production service would collect account details, project briefs, proposals, and messages so productions and providers can work together.</p>
      <h2>What this preview stores</h2>
      <p>The preview keeps a signed-in profile, posted projects, and submitted proposals in your browser’s local or session storage. Passwords are not stored. Nothing is sent to a server unless <span class="text-foam">VITE_API_BASE_URL</span> is configured.</p>
      <h2>Information a production service would collect</h2>
      <p>Account name, email, account type, capabilities, profile media, project listings, proposals, and support messages. Showreels would be stored for protected playback. Payment details are not part of this frontend.</p>
      <h2>How it would be used</h2>
      <p>To operate accounts, show portfolios, deliver proposals to the hiring organization, and keep project communication attached to a listing. RebbaStudio would not sell profile data as a marketing list.</p>
      <h2>Media</h2>
      <p>Portfolio stills and showreels are planned for object storage and protected streaming. This preview loads sample photography from a public image host and does not upload files.</p>
      <h2>Contact</h2>
      <p>Privacy questions about the product can be sent through the contact form. Use hello@rebbastudio.example only as a sample address.</p>
    </Container>
  </div>
</template>
