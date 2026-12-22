<script setup lang="ts">
import AppButton from '@/components/ui/AppButton.vue'
import Container from '@/components/ui/Container.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
</script>

<template>
  <div>
    <PageHeader
      eyebrow="RebbaStudio"
      title="A marketplace built only for visual effects."
      text="Create Beyond Reality. RebbaStudio exists so productions and VFX professionals can find each other without leaving the language of the craft."
    />
    <Container class="space-y-16 py-14 md:py-20">
      <section class="max-w-3xl">
        <h2 class="text-2xl font-semibold">What RebbaStudio is</h2>
        <p class="mt-4 text-base leading-8 text-muted">
          RebbaStudio is a VFX freelancing marketplace. It connects freelancers, independent teams, registered studios, and production companies that need modelling, animation, compositing, FX, environments, and finishing. It is not a general board with a film category added on.
        </p>
        <p class="mt-4 text-base leading-8 text-muted">
          The public site uses the RebbaStudio API for accounts, profiles, project listings, and proposals. Showreel publication, object storage, protected playback, and live calling depend on the services configured for that deployment.
        </p>
      </section>
      <section class="grid gap-4 md:grid-cols-2">
        <article class="rounded-2xl border border-line bg-card p-6">
          <h2 class="text-xl font-semibold">Why it was created</h2>
          <p class="mt-3 text-sm leading-7 text-muted">
            Hiring for shots still happens through private lists and inboxes. Good artists are hard to find if you do not already know them, and good productions are hard to see if your reel is on a site built for every other trade. RebbaStudio was created to put both sides in a directory that assumes Nuke, Houdini, plates, and delivery.
          </p>
        </article>
        <article class="rounded-2xl border border-line bg-card p-6">
          <h2 class="text-xl font-semibold">Mission</h2>
          <p class="mt-3 text-sm leading-7 text-muted">
            Make it straightforward for a production to publish a VFX package and for a specialist to answer it with the right reel, software, and schedule.
          </p>
        </article>
        <article class="rounded-2xl border border-line bg-card p-6 md:col-span-2">
          <h2 class="text-xl font-semibold">Vision</h2>
          <p class="mt-3 text-sm leading-7 text-muted">
            A professional home for the VFX community: discovery, proposals, protected showreels, and production communication in one place, with the same care a facility gives a shot review.
          </p>
        </article>
      </section>
      <section class="grid gap-8 lg:grid-cols-2">
        <div>
          <h2 class="text-2xl font-semibold">How it supports VFX professionals</h2>
          <p class="mt-4 text-sm leading-7 text-muted">
            Freelancers, teams, and studios keep a profile led by work: gallery, showreel, software, credits, and availability. They can look for projects in their department and submit a proposal that talks about shots, not slogans.
          </p>
        </div>
        <div>
          <h2 class="text-2xl font-semibold">How it helps production companies</h2>
          <p class="mt-4 text-sm leading-7 text-muted">
            Organizations publish a brief with budget, deadline, shot count, software, and deliverables. They review people and studios who already work in that discipline, then hire and keep the package in one listing.
          </p>
        </div>
      </section>
      <section class="rounded-3xl border border-line bg-panel p-8">
        <h2 class="text-2xl font-semibold">A place for the VFX community</h2>
        <p class="mt-4 max-w-3xl text-sm leading-7 text-muted">
          The role of RebbaStudio is to connect the people who make images with the productions that need them — artists, independent crews, facilities, and the companies hiring them — without asking either side to translate their work into a generic freelance template.
        </p>
        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
          <AppButton to="/register">Join RebbaStudio</AppButton>
          <AppButton to="/contact" variant="secondary">Contact Us</AppButton>
        </div>
      </section>
    </Container>
  </div>
</template>
