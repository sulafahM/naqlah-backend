<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SplFileObject;

class RoadmapSkillSeeder extends Seeder
{
    public function run(): void
    {
        $file = new SplFileObject(database_path('data/career_skill_profiles.csv'));
        $file->setFlags(SplFileObject::READ_CSV);
        $file->setCsvControl(',', '"', '');
        $header = $file->fgetcsv();
        if (! is_array($header) || array_filter($header, 'is_string') !== $header) {
            throw new \RuntimeException('Invalid skill profile header.');
        }
        foreach ($file as $values) {
            if (! is_array($values) || $values === [null]) {
                continue;
            }
            $row = array_combine($header, $values);
            if ($row['score_eligible'] === 'false') {
                DB::table('skills')->insertOrIgnore(['skill_name' => $row['canonical_skill'], 'category' => 'Technical']);
            }
        }
    }
}
