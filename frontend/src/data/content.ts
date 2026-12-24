import type { FaqItem, ServiceOffering, Testimonial } from '@/types'
import { still } from '@/utils/media'

export const testimonials: Testimonial[] = [
  {
    id: 't1',
    quote:
      'We posted a 40-shot comp package and heard from artists who already work in Nuke every week. The conversations started with plates and delivery, not generic pitches.',
    name: 'Elena Vasquez',
    role: 'VFX Producer',
    organization: 'Halcyon Pictures',
  },
  {
    id: 't2',
    quote:
      'The profile is built around the reel and the software we actually run. It is the first marketplace listing that feels like a studio directory instead of a gig board.',
    name: 'Marcus Adeyemi',
    role: 'Head of CG',
    organization: 'Helio Frame',
  },
  {
    id: 't3',
    quote:
      'Our commercial unit needed a matchmove lead for two weeks. We filtered by PFTrack and availability and had a shortlist the same afternoon.',
    name: 'Ines Morel',
    role: 'Executive Producer',
    organization: 'Aether Atelier',
  },
]

export const benefits: Array<{ title: string; text: string }> = [
  {
    title: 'VFX-focused professional network',
    text: 'The roster is limited to visual effects artists, teams, studios, and the productions that hire them.',
  },
  {
    title: 'Specialized creative talent',
    text: 'Search by department, software, and years on the floor — compositors, TDs, riggers, and designers, not generalists by default.',
  },
  {
    title: 'Studio discovery',
    text: 'Compare boutique vendors and larger facilities by location, team size, and the kind of work they finish.',
  },
  {
    title: 'Project collaboration',
    text: 'Briefs, proposals, and hiring stay attached to the shot package instead of scattering across inboxes.',
  },
  {
    title: 'Portfolio and showreel presentation',
    text: 'Profiles lead with stills and reels so supervisors can judge the work before the call.',
  },
  {
    title: 'Production workflow management',
    text: 'Budgets, deadlines, shot counts, deliverables, and NDA flags live on the project, where production expects them.',
  },
]

export const faq: FaqItem[] = [
  {
    question: 'What is RebbaStudio?',
    answer:
      'RebbaStudio is a marketplace for visual effects. Productions publish shot-based work. Freelancers, independent teams, and studios present portfolios and offer services in specific VFX disciplines.',
  },
  {
    question: 'Who is it for?',
    answer:
      'VFX freelancers, independent teams, registered studios, production companies, and organizations hiring for modelling, animation, compositing, FX, and related departments.',
  },
  {
    question: 'How is this different from a general freelance marketplace?',
    answer:
      'Every category, filter, and profile is built around VFX production: software, shot counts, showreels, deliverables, and department experience. It is not a board for unrelated freelance work.',
  },
  {
    question: 'Can a studio both hire and take on work?',
    answer:
      'Yes. A studio account can offer services and hire additional artists. Freelancers and production companies can also choose one or both capabilities during registration.',
  },
  {
    question: 'What does a project listing include?',
    answer:
      'A listing carries the category, software, required skills, budget range, deadline, shot count, deliverables, timeline, attachments, and whether an NDA is required.',
  },
  {
    question: 'How are showreels handled?',
    answer:
      'A provider can submit an existing YouTube link or upload a video for admin review. A showreel appears on the public profile only after it is approved. Protected Bunny Stream playback is used only when that service is configured.',
  },
  {
    question: 'Is this website a live marketplace?',
    answer:
      'The site uses the RebbaStudio API for accounts, profiles, project listings, and proposals. Inbox email, object storage, Bunny Stream, and LiveKit work only after those services are configured for the deployment.',
  },
  {
    question: 'How do proposals work?',
    answer:
      'A verified provider submits a proposal from a project page. The hiring account can review that proposal and accept it. Acceptance creates an assignment for the selected provider.',
  },
]

export const services: ServiceOffering[] = [
  {
    slug: '3d-modelling',
    name: '3D Modelling',
    summary: 'Production modelling for props, vehicles, sets, and hero assets.',
    description:
      'Modellers on RebbaStudio build assets that survive layout, lookdev, and lighting. Briefs call out scale, poly budgets, and the package the asset has to enter — Maya, Blender, or a real-time engine.',
    image: still.arch,
    examples: ['Vehicle hard-surface for a night driving film', 'Hero prop library for an episodic kitchen set'],
    tools: ['Maya', 'Blender', 'ZBrush'],
  },
  {
    slug: 'animation',
    name: 'Animation',
    summary: 'Character performance and layout animation for film, episodic, and cinematics.',
    description:
      'Animation work is posted by shot and sequence. Studios review reels for body mechanics, facial performance, and the ability to hit a photographed camera.',
    image: still.stage,
    examples: ['Creature performance for a game cinematic', 'Dialogue acting on a stylized short'],
    tools: ['Maya', 'Blender'],
  },
  {
    slug: 'vfx-compositing',
    name: 'VFX Compositing',
    summary: 'Shot finishing that puts CG, paint, and plates in one image.',
    description:
      'Compositing listings specify shot count, plate format, and the comp package. Artists show integration work — grain, lens, atmosphere — rather than title sequences alone.',
    image: still.edit,
    examples: ['Night exterior CG street into anamorphic plates', 'Beauty work and sky replacement for a commercial'],
    tools: ['Nuke', 'Silhouette', 'DaVinci Resolve'],
  },
  {
    slug: 'rotoscoping',
    name: 'Rotoscoping',
    summary: 'Mattes cut for extraction, paint, and downstream comp.',
    description:
      'Roto packages list shot difficulty, motion blur, and delivery shapes. The work is hired as production support with frame ranges and review rounds, not as an afterthought.',
    image: still.screen,
    examples: ['Hair and motion-blur roto for a dialogue scene', 'Screen replacement prep across an office sequence'],
    tools: ['Silhouette', 'Mocha Pro', 'Nuke'],
  },
  {
    slug: 'matchmoving',
    name: 'Matchmoving',
    summary: 'Camera and object tracks that hold up in layout and comp.',
    description:
      'Matchmove briefs include lens notes, witness cameras, and whether the solve must drive CG set extension or a locked object track.',
    image: still.camera,
    examples: ['Handheld dialogue solve for set extension', 'Object track on a moving vehicle panel'],
    tools: ['PFTrack', 'SynthEyes', 'Maya'],
  },
  {
    slug: 'fx-simulation',
    name: 'FX Simulation',
    summary: 'Fire, water, destruction, particles, and creature effects.',
    description:
      'FX listings name the solver, the shot length, and the cache or render deliverable. Supervisors look for work that reads at photographic scale, not only technical reels.',
    image: still.fire,
    examples: ['Practical-scale flood through a station corridor', 'Dust and debris for a building collapse'],
    tools: ['Houdini', 'EmberGen', 'Arnold'],
  },
  {
    slug: 'character-creation',
    name: 'Character Creation',
    summary: 'Hero characters and creatures modelled, sculpted, and shaded for production.',
    description:
      'Character briefs cover likeness, creature design, and the handoff into rigging. Portfolios are judged on anatomy, surface detail, and turntables under lighting.',
    image: still.fox,
    examples: ['Photoreal supporting creature for a feature', 'Stylized lead for an animated short'],
    tools: ['ZBrush', 'Maya', 'Mari', 'Substance 3D Painter'],
  },
  {
    slug: 'environment-design',
    name: 'Environment Design',
    summary: 'Digital locations, set extensions, and real-time worlds.',
    description:
      'Environment artists build places the camera can live in. Listings distinguish full CG environments from extensions that have to marry a photographed plate.',
    image: still.peaks,
    examples: ['Coastal town extension for a feature plate', 'Real-time interior for a branded experience'],
    tools: ['Unreal Engine', 'Houdini', 'Substance 3D Painter'],
  },
  {
    slug: 'motion-graphics',
    name: 'Motion Graphics',
    summary: 'Titles, screen graphics, and designed motion inside the picture.',
    description:
      'Motion work on RebbaStudio sits next to VFX, not in a separate design marketplace. Briefs cover title sequences, in-camera screens, and broadcast packages for film and advertising.',
    image: still.neon,
    examples: ['Main title for a limited series', 'In-world interface graphics for a tech commercial'],
    tools: ['Cinema 4D', 'After Effects', 'Redshift'],
  },
  {
    slug: 'cgi-advertising',
    name: 'CGI Advertising',
    summary: 'Product films, pack shots, and commercial CGI from lookdev to finish.',
    description:
      'Advertising listings move on shorter schedules. Studios and artists show beauty lighting, accurate materials, and comp that survives a brand review.',
    image: still.watch,
    examples: ['Macro product film for a watch launch', 'Night automotive spot with full CG car'],
    tools: ['Cinema 4D', 'Redshift', 'Nuke', 'Houdini'],
  },,
  {
    slug: 'texturing-and-shading',
    name: 'Texturing and Shading',
    summary: 'Production textures, material authoring, and look development for hero assets.',
    description: 'Texturing and shading briefs cover UV-aware texture sets, physically based materials, shader setup, and lighting-ready handoff for assets moving into production.',
    image: still.paint,
    examples: ['Creature skin and scale materials for a feature asset', 'Product surface lookdev for a premium CGI campaign'],
    tools: ['Mari', 'Substance 3D Painter', 'Maya', 'Arnold'],
  },
  {
    slug: 'rigging',
    name: 'Rigging',
    summary: 'Deformation-ready character, creature, and prop rigs for shot production.',
    description: 'Rigging services cover animator-friendly controls, deformation tests, facial systems, and reliable handoff into layout and animation.',
    image: still.robot,
    examples: ['Hero creature body and facial rig for a cinematic', 'Mechanical prop rig for a transformation sequence'],
    tools: ['Maya', 'Python', 'Blender'],
  }
]

export const socialLinks = [
  { label: 'LinkedIn', href: 'https://www.linkedin.com' },
  { label: 'Instagram', href: 'https://www.instagram.com' },
  { label: 'X', href: 'https://x.com' },
  { label: 'Vimeo', href: 'https://vimeo.com' },
]
