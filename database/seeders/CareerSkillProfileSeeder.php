<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplFileObject;

class CareerSkillProfileSeeder extends Seeder
{
    public function run(): void
    {
        $file = new SplFileObject(database_path('data/career_skill_profiles.csv'));
        $header = $file->fgetcsv(',', '"', '');
        if (! is_array($header) || array_filter($header, 'is_string') !== $header) {
            throw new RuntimeException('Invalid career skill profile header.');
        }
        DB::transaction(function () use ($file, $header) {
            $paths = DB::table('career_paths')->orderBy('path_id')->lockForUpdate()->pluck('path_id', 'name');
            $expected = [];
            while (! $file->eof()) {
                $values = $file->fgetcsv(',', '"', '');
                if ($values === false || $values === [null]) {
                    continue;
                }
                $row = array_combine($header, $values);
                if ($row['score_eligible'] !== 'true') {
                    continue;
                }
                $path = $paths->get($row['pathway']) ?? throw new RuntimeException('Missing pathway: '.$row['pathway']);
                $skill = $row['canonical_skill'];
                DB::table('skills')->insertOrIgnore(['skill_name' => $skill, 'category' => 'Technical']);
                $skillId = DB::table('skills')->where('skill_name', $skill)->soleValue('skill_id');
                $expected[$path][] = $skillId;
                DB::table('career_path_skills')->upsert([
                    ['path_id' => $path, 'skill_id' => $skillId, 'is_foundational' => $row['skill_class'] === 'foundational'],
                ], ['path_id', 'skill_id'], ['is_foundational']);
                DB::table('career_paths')->where('path_id', $path)->update(['profile_version' => $row['profile_version']]);
            }
            foreach ($expected as $path => $ids) {
                if (DB::table('career_path_skills')->where('path_id', $path)->whereNotIn('skill_id', $ids)->exists()) {
                    throw new RuntimeException("Existing requirements differ from the CSV for path $path. Review before importing.");
                }
            }
        });
    }
}
