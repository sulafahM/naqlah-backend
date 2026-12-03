<?php

use App\Enums\SkillSource;
use App\Models\User;
use App\Services\PythonSkillExtractor;
use Laravel\Sanctum\Sanctum;

it('saves editable tags, extracts pending suggestions and preserves confirmed skills on deletion', function () {
    $student = User::create(['full_name' => 'One', 'email' => 'work@example.test', 'password_hash' => 'password']);
    Sanctum::actingAs($student);
    $url = '/api/practical-works';
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'projects');
    $id = $this->postJson($url, ['title' => 'Planner', 'work_type' => 'project', 'concepts' => ['React', 'SQL']])
        ->assertCreated()->assertJsonPath('project.concepts', ['React', 'SQL'])->json('project.work_id');
    $this->patchJson("$url/$id", ['concepts' => ['Git', 'git']])->assertUnprocessable();
    $this->patchJson("$url/$id", ['description' => 'Used a database', 'concepts' => ['SQL']])->assertOk();
    $this->getJson("$url/$id")->assertJsonPath('project.concepts', ['SQL'])->assertJsonPath('project.description', 'Used a database');
    $this->mock(PythonSkillExtractor::class)->shouldReceive('extract')->once()
        ->with(SkillSource::PracticalWork, "Used a database\nSQL", null, null)
        ->andReturn(['skills' => ['sql'], 'dictionary_version' => 'test', 'text' => "Used a database\nSQL"]);
    $candidate = $this->postJson('/api/skill-extraction/practical-work', ['source_id' => $id])->assertOk()
        ->assertJsonPath('data.candidates.0.status', 'pending')->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$candidate/confirm")->assertOk();
    $other = User::create(['full_name' => 'Other', 'email' => 'otherwork@example.test', 'password_hash' => 'password']);
    Sanctum::actingAs($other);
    $this->getJson("$url/$id")->assertNotFound();
    $this->deleteJson("$url/$id")->assertNotFound();
    Sanctum::actingAs($student);
    $this->deleteJson("$url/$id")->assertOk();
    $this->getJson($url)->assertJsonCount(0, 'projects');
    $this->getJson('/api/student-skills/candidates')->assertJsonCount(0, 'data');
    $this->getJson('/api/student-skills/confirmed')->assertJsonPath('data.0.skill_name', 'sql');
});
