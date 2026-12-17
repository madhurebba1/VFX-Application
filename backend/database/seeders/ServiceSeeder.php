<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $tools = [
            '3d-modelling' => ['Maya', 'Blender', 'ZBrush'],
            'texturing-and-shading' => ['Substance Painter', 'Mari', 'Arnold'],
            'rigging' => ['Maya', 'mGear'],
            'animation' => ['Maya', 'Blender'],
            'vfx-compositing' => ['Nuke', 'Silhouette'],
            'rotoscoping' => ['Silhouette', 'Nuke'],
            'matchmoving' => ['PFTrack', 'SynthEyes', '3DEqualizer'],
            'fx-simulation' => ['Houdini', 'Embergen'],
            'environment-design' => ['Unreal Engine', 'Blender', 'SpeedTree'],
            'character-creation' => ['ZBrush', 'Maya', 'Substance Painter'],
            'motion-graphics' => ['After Effects', 'Cinema 4D'],
            'cgi-advertising' => ['Cinema 4D', 'Octane', 'Nuke'],
        ];

        foreach (Category::query()->orderBy('sort_order')->get() as $category) {
            Service::query()->updateOrCreate(
                ['slug' => $category->slug],
                [
                    'category_id' => $category->id,
                    'name' => $category->name,
                    'summary' => $category->description,
                    'description' => $category->description.' Providers list this discipline with the software and shot context a production needs.',
                    'tools' => $tools[$category->slug] ?? [],
                    'examples' => [],
                    'sort_order' => $category->sort_order,
                ],
            );
        }
    }
}
