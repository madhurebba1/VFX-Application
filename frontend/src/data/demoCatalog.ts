import type { Studio } from '@/types'
import { projects } from '@/data/projects'
import { talent } from '@/data/talent'
import { studios } from '@/data/studios'
import { services } from '@/data/content'
import { still } from '@/utils/media'

// Clearly illustrative pre-launch content. Never use these records for authenticated marketplace workflows.
export const demoProjects = projects
export const demoTalent = talent
export const demoStudios = studios

export const demoTeams: Studio[] = [
  {
    id: 'demo-team-framecraft',
    slug: 'framecraft-vfx-team',
    name: 'FrameCraft VFX Team',
    mark: 'FC',
    cover: still.cinema,
    location: 'Hyderabad, India',
    specializations: ['VFX Compositing', 'Rotoscoping', 'Matchmoving'],
    teamSize: 6,
    sizeCategory: 'boutique',
    founded: '2021',
    description: 'Illustrative independent team covering shot preparation, camera tracking, roto and final compositing.',
    about: 'A sample independent VFX team profile showing how a real team can present its disciplines, pipeline, members and portfolio after launch.',
    portfolio: [
      { id: 'fc-1', title: 'Night street extension', category: 'VFX Compositing', image: still.night, description: 'Illustrative environment integration and final comp.' },
      { id: 'fc-2', title: 'Character extraction', category: 'Rotoscoping', image: still.screen, description: 'Illustrative roto and matte preparation.' },
    ],
    showreelPoster: still.edit,
    services: ['Shot compositing', 'Rotoscoping', 'Camera tracking'],
    featuredProjects: [
      { title: 'Night street extension', category: 'VFX Compositing', image: still.night, year: '2026' },
    ],
    team: [
      { name: 'Aarav Rao', role: 'Compositing Lead (sample)' },
      { name: 'Mira Das', role: 'Roto Artist (sample)' },
      { name: 'Dev Shah', role: 'Matchmove Artist (sample)' },
    ],
  },
  {
    id: 'demo-team-pixel-forge',
    slug: 'pixel-forge-collective',
    name: 'Pixel Forge Collective',
    mark: 'PF',
    cover: still.fluid,
    location: 'Pune, India',
    specializations: ['3D Modelling', 'Texturing and Shading', 'Look Development'],
    teamSize: 5,
    sizeCategory: 'boutique',
    founded: '2022',
    description: 'Illustrative asset team for modelling, surfacing and look-development handoffs.',
    about: 'A sample team profile for pre-launch presentation. All names, projects and credits are fictional examples.',
    portfolio: [
      { id: 'pf-1', title: 'Hero prop asset', category: '3D Modelling', image: still.robot, description: 'Illustrative hard-surface asset presentation.' },
      { id: 'pf-2', title: 'Material study', category: 'Texturing and Shading', image: still.paint, description: 'Illustrative material and surface look development.' },
    ],
    showreelPoster: still.mesh,
    services: ['Asset modelling', 'Texturing', 'Look development'],
    featuredProjects: [
      { title: 'Hero prop asset', category: '3D Modelling', image: still.robot, year: '2026' },
    ],
    team: [
      { name: 'Nia Kapoor', role: 'Modelling Lead (sample)' },
      { name: 'Kabir Sen', role: 'Texture Artist (sample)' },
    ],
  },
]

export const demoServices = services

const demoIds = new Set([
  ...demoProjects.map((item) => String(item.id)),
  ...demoTalent.map((item) => String(item.id)),
  ...demoStudios.map((item) => String(item.id)),
  ...demoTeams.map((item) => String(item.id)),
])

export function isDemoCatalog(items: Array<{ id: string | number }>): boolean {
  return items.length > 0 && items.every((item) => demoIds.has(String(item.id)))
}
