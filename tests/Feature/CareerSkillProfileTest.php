<?php

use App\Models\User;
use Database\Seeders\CareerSkillProfileSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('loads each eligible requirement once and matches a confirmed skill by its existing ID', function () {
    $counts = ['Web Development' => 7, 'Mobile Application Development' => 4, 'Cybersecurity' => 5,
        'AI & Machine Learning' => 6, 'Network Engineering' => 3, 'Data Analytics' => 7];
    foreach (array_keys($counts) as $name) {
        DB::table('career_paths')->insert(['name' => $name]);
    }
    $html = DB::table('skills')->insertGetId(['skill_name' => 'html', 'category' => 'Technical'], 'skill_id');
    $student = User::create(['full_name' => 'Tester', 'email' => 'tester@example.test', 'password_hash' => 'unused']);
    Sanctum::actingAs($student);
    DB::table('student_skills')->insert(['user_id' => $student->getKey(), 'skill_id' => $html, 'confirmed_at' => now()]);
    $this->seed(CareerSkillProfileSeeder::class);
    $this->seed(CareerSkillProfileSeeder::class);
    $careers = $this->getJson('/api/career-matches')->assertOk()->assertJsonPath('ranking_basis', 'skill_match')
        ->assertJsonPath('careers.0.name', 'Web Development')->assertJsonPath('careers.0.skill_match', 14.29)
        ->assertJsonCount(1, 'careers.0.gap.matched')->assertJsonCount(6, 'careers.0.gap.missing')->json('careers');
    foreach ($careers as $career) {
        expect($career['gap']['required'])->toHaveCount($counts[$career['name']]);
    }
});
