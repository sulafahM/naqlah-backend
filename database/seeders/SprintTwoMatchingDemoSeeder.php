<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SprintTwoMatchingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Use synthetic data only in a local or testing environment.');
        }

        DB::transaction(function () {
            $profiles = [
                'Demo Web' => ['demo_html' => true, 'demo_css' => true, 'demo_javascript' => false],
                'Demo Data' => ['demo_sql' => true, 'demo_analysis' => false],
                'Demo Systems' => [],
            ];

            foreach ($profiles as $name => $skills) {
                DB::table('career_paths')->upsert([
                    ['name' => $name, 'profile_version' => 'synthetic-v1'],
                ], ['name'], ['profile_version']);
                $pathId = DB::table('career_paths')->where('name', $name)->value('path_id');

                foreach ($skills as $skill => $foundational) {
                    DB::table('skills')->insertOrIgnore(['skill_name' => $skill, 'category' => 'Synthetic demo']);
                    $skillId = DB::table('skills')->where('skill_name', $skill)->value('skill_id');
                    DB::table('career_path_skills')->upsert([
                        ['path_id' => $pathId, 'skill_id' => $skillId, 'is_foundational' => $foundational],
                    ], ['path_id', 'skill_id'], ['is_foundational']);
                }

                foreach (['Would you enjoy learning about this work?', 'Would you enjoy a project in this area?'] as $question) {
                    if (! DB::table('interest_questions')->where('path_id', $pathId)->where('question_text', $question)->exists()) {
                        DB::table('interest_questions')->insert(['path_id' => $pathId, 'question_text' => $question]);
                    }
                }
            }
        });
    }
}
