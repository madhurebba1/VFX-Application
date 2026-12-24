# RebbaStudio public catalogue fixes

This source package contains targeted pre-launch public catalogue changes.

## Updated files
- `frontend/src/services/catalog.ts`
  - Guest-only fallback to clearly identified local demo catalog data when the public API is unavailable or returns no public rows.
  - Authenticated requests never receive fictional demo records as a fallback.
  - Demo detail routes resolve to their matching demo profile/project records for guests.
- `frontend/src/data/demoCatalog.ts` (new)
  - Centralizes existing sample projects, talent and studios, plus two independent VFX team examples and sample service offerings. The sample project catalog now covers all 12 VFX categories.
- `frontend/src/components/sections/FeaturedProjects.vue`
- `frontend/src/components/sections/FeaturedTalent.vue`
- `frontend/src/components/sections/FeaturedStudios.vue`
  - Home featured sections now render demo catalog data and show an illustrative-content disclosure.
- `frontend/src/views/public/TalentExploreView.vue`
- `frontend/src/views/public/TeamsExploreView.vue`
- `frontend/src/views/public/StudiosExploreView.vue`
- `frontend/src/views/public/ProjectsExploreView.vue`
- `frontend/src/views/public/ServicesView.vue`
- `frontend/src/views/public/ProjectDetailView.vue`
  - Public catalogue pages disclose when sample content is displayed.
- `frontend/src/components/sections/TestimonialsSection.vue`
  - Adds portrait thumbnails to the existing illustrative testimonial cards. Existing testimonial wording is unchanged.
- `frontend/src/components/layout/AppHeader.vue`
  - Hides `Post a Project` from guests on desktop and mobile. Shows it only to signed-in accounts with hiring capability.
  - The `Join as Talent` and Login components are not modified.
- `frontend/src/data/projects.ts`
- `frontend/src/data/content.ts`
  - Sample-only project budgets use INR to match the platform's configured initial currency.

## Important notes
- Demo names, organizations, profiles, project briefs and team members are illustrative examples, not verified real users, studios, clients, reviews or active job opportunities.
- Demo fallback is guest-only. Authenticated users continue to see live API data or the actual API error; fictional records are not inserted into the database.
- No backend migrations, payment code, media architecture, Login page or Join as Talent feature were changed.
- The API connection itself still needs to be checked against the port and CORS configuration used by the running backend. A guest may see demo content while the API is unavailable, but this does not mean the API connection is repaired.

## Validation
The ZIP was inspected and the edited source files were checked for malformed inserted line breaks. A production build was not run in this environment because `frontend/node_modules` is not included in the uploaded archive. Run `npm ci` and `npm run build` in the frontend folder on the development machine.
