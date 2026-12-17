<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['3D Modelling', '3d-modelling', 'Hard-surface assets, props, vehicles, and production modelling.'],
            ['Texturing and Shading', 'texturing-and-shading', 'Look development, materials, and lighting-ready shading.'],
            ['Rigging', 'rigging', 'Character, creature, and prop rigs built for animation.'],
            ['Animation', 'animation', 'Character performance, layout animation, and final motion.'],
            ['VFX Compositing', 'vfx-compositing', 'Shot finishing, integration, and CG into photographed plates.'],
            ['Rotoscoping', 'rotoscoping', 'Precise mattes for extraction, paint, and comp support.'],
            ['Matchmoving', 'matchmoving', 'Camera tracks, object tracks, and layout that holds in comp.'],
            ['FX Simulation', 'fx-simulation', 'Fire, water, destruction, cloth, and creature effects.'],
            ['Environment Design', 'environment-design', 'Worlds, sets, and digital locations for film and real-time.'],
            ['Character Creation', 'character-creation', 'Hero characters and creatures from sculpt to turntable.'],
            ['Motion Graphics', 'motion-graphics', 'Titles, broadcast packages, and designed motion for picture.'],
            ['CGI Advertising', 'cgi-advertising', 'Product films, beauty renders, and commercial finishing.'],
        ];

        foreach ($categories as $index => [$name, $slug, $description]) {
            Category::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $description,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}
