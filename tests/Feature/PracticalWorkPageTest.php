<?php

use App\Enums\SkillSource;
use App\Models\User;
use App\Services\PythonSkillExtractor;
use Laravel\Sanctum\Sanctum;

it('saves editable tags, extracts pending suggestions and removes solely supported skills on deletion', function () {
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
    $this->getJson('/api/student-skills/confirmed')->assertJsonCount(0, 'data');
});

it('drops stale work evidence and keeps independent work, CV and manual confirmations', function () {
    Sanctum::actingAs(User::factory()->create());
    $extractor = $this->mock(PythonSkillExtractor::class);
    $extractor->shouldReceive('extract')->andReturnUsing(function ($source, string $text) {
        $skills = array_values(array_filter(['html', 'php', 'sql', 'git'], fn ($name) => str_contains($text, $name)));

        return ['skills' => $skills, 'text' => $text, 'dictionary_version' => 'test'];
    });
    $workIds = [];
    foreach ([['html', 'php', 'sql', 'git'], ['sql']] as $concepts) {
        $id = $this->postJson('/api/practical-works', ['title' => 'Lab', 'work_type' => 'lab', 'concepts' => $concepts])
            ->assertCreated()->json('project.work_id');
        $workIds[] = $id;
        $candidates = $this->postJson('/api/skill-extraction/practical-work', ['source_id' => $id])->assertOk()->json('data.candidates');
        foreach ($candidates as $candidate) {
            $this->postJson('/api/student-skills/candidates/'.$candidate['candidate_id'].'/confirm')->assertOk();
        }
    }
    $cvId = $this->postJson('/api/skill-extraction/cv', ['text' => 'Technical Skills git'])
        ->assertOk()->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$cvId/confirm")->assertOk();
    $manual = '/api/student-skills/confirmed';
    $html = $this->postJson($manual, ['skill_name' => ' HTML '])->assertOk()->json('data.skill_id');
    $this->postJson($manual, ['skill_name' => 'html'])->assertOk()->assertJsonPath('data.skill_id', $html);

    $this->patchJson('/api/practical-works/'.$workIds[0], ['concepts' => ['html']])->assertOk();
    $this->getJson($manual)->assertOk()->assertJsonCount(3, 'data')->assertJsonMissing(['skill_name' => 'php']);
    $remaining = collect($this->getJson('/api/student-skills/candidates')->assertOk()->json('data'));
    expect($remaining->where('source_type', 'practical_work')->where('source_id', $workIds[0])->pluck('skill_name')->all())->toBe(['html']);
    foreach ($workIds as $id) {
        $this->deleteJson("/api/practical-works/$id")->assertOk();
    }
    $this->getJson($manual)->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.skill_name', 'git')->assertJsonPath('data.1.skill_name', 'html');
    $this->deleteJson("$manual/$html")->assertOk();
    $this->getJson($manual)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.skill_name', 'git');
});

it('scopes manual changes to the signed-in student and normalizes repeated manual entries', function () {
    $owner = User::factory()->create();
    Sanctum::actingAs($owner);
    $url = '/api/student-skills/confirmed';
    $id = $this->postJson($url, ['skill_name' => ' Data   Analysis '])->assertOk()->json('data.skill_id');
    $this->postJson($url, ['skill_name' => 'data analysis'])->assertOk()->assertJsonPath('data.skill_id', $id);
    Sanctum::actingAs(User::factory()->create());
    $this->deleteJson("$url/$id")->assertOk();
    $this->getJson($url)->assertJsonCount(0, 'data');
    Sanctum::actingAs($owner);
    $this->getJson($url)->assertJsonCount(1, 'data')->assertJsonPath('data.0.skill_name', 'data analysis');
});

it('rolls back an edit and retains its evidence if re-extraction fails', function () {
    Sanctum::actingAs(User::factory()->create());
    $extractor = $this->mock(PythonSkillExtractor::class);
    $extractor->shouldReceive('extract')->once()->ordered()
        ->andReturn(['skills' => ['sql'], 'text' => 'sql', 'dictionary_version' => 'test']);
    $extractor->shouldReceive('extract')->once()->ordered()->andReturnUsing(fn () => abort(503));
    $id = $this->postJson('/api/practical-works', ['title' => 'Lab', 'work_type' => 'lab', 'concepts' => ['sql']])
        ->assertCreated()->json('project.work_id');
    $candidate = $this->postJson('/api/skill-extraction/practical-work', ['source_id' => $id])
        ->assertOk()->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$candidate/confirm")->assertOk();
    $this->patchJson("/api/practical-works/$id", ['concepts' => ['git']])->assertStatus(503);
    $this->getJson("/api/practical-works/$id")->assertJsonPath('project.concepts', ['sql']);
    $this->getJson('/api/student-skills/confirmed')->assertJsonPath('data.0.skill_name', 'sql');
});
