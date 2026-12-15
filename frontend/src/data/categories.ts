import type { Category } from '@/types'
import { still } from '@/utils/media'

export const categories: Category[] = [
  {
    slug: '3d-modelling',
    name: '3D Modelling',
    description: 'Hard-surface assets, props, vehicles, and production modelling.',
    image: still.arch,
  },
  {
    slug: 'texturing-and-shading',
    name: 'Texturing and Shading',
    description: 'Look development, materials, and lighting-ready shading.',
    image: still.paint,
  },
  {
    slug: 'rigging',
    name: 'Rigging',
    description: 'Character, creature, and prop rigs built for animation.',
    image: still.robot,
  },
  {
    slug: '3d-animation',
    name: '3D Animation',
    description: 'Character performance, layout animation, and final motion.',
    image: still.stage,
  },
  {
    slug: 'vfx-compositing',
    name: 'VFX Compositing',
    description: 'Shot finishing, integration, and CG into photographed plates.',
    image: still.edit,
  },
  {
    slug: 'rotoscoping',
    name: 'Rotoscoping',
    description: 'Precise mattes for extraction, paint, and comp support.',
    image: still.screen,
  },
  {
    slug: 'matchmoving',
    name: 'Matchmoving',
    description: 'Camera tracks, object tracks, and layout that holds in comp.',
    image: still.camera,
  },
  {
    slug: 'fx-simulation',
    name: 'FX Simulation',
    description: 'Fire, water, destruction, cloth, and creature effects.',
    image: still.fire,
  },
  {
    slug: 'environment-design',
    name: 'Environment Design',
    description: 'Worlds, sets, and digital locations for film and real-time.',
    image: still.peaks,
  },
  {
    slug: 'character-creation',
    name: 'Character Creation',
    description: 'Hero characters and creatures from sculpt to turntable.',
    image: still.fox,
  },
  {
    slug: 'motion-graphics',
    name: 'Motion Graphics',
    description: 'Titles, broadcast packages, and designed motion for picture.',
    image: still.neon,
  },
  {
    slug: 'cgi-advertising',
    name: 'CGI Advertising',
    description: 'Product films, beauty renders, and commercial finishing.',
    image: still.watch,
  },
]
