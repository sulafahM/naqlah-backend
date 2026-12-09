<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

it('reflects persisted skill, pathway and activity changes across all four dashboard states', function () {
    $student = User::factory()->create([
        'full_name' => 'Dashboard Student',
        'email' => 'dashboard@example.test',
        'academic_major' => null,
    ]);
    Sanctum::actingAs($student);
    $summary = '/api/dashboard/summary';
    $progress = '/api/dashboard/progress';
    $this->getJson($summary)->assertOk()->assertJsonPath('state', 'new')
        ->assertJsonPath('profile.user_id', $student->getKey())->assertJsonPath('progress', null);
    $this->getJson($progress)->assertOk()->assertExactJson(['progress' => null]);

    $react = DB::table('skills')->insertGetId(['skill_name' => 'React', 'category' => 'Technical'], 'skill_id');
    $git = DB::table('skills')->insertGetId(['skill_name' => 'Git', 'category' => 'Technical'], 'skill_id');
    $candidate = DB::table('candidate_skills')->insertGetId([
        'user_id' => $student->getKey(),
        'skill_id' => $git,
        'source_type' => 'practical_work',
        'source_id' => 1,
        'status' => 'pending',
    ], 'candidate_id');
    DB::table('candidate_skills')->insert([
        'user_id' => $student->getKey(),
        'skill_id' => $react,
        'source_type' => 'external_course',
        'source_id' => 2,
        'status' => 'pending',
    ]);
    $this->getJson($summary)->assertJsonCount(0, 'confirmed_skills');
    $this->postJson("/api/student-skills/candidates/$candidate/confirm")->assertOk();
    $this->getJson($summary)->assertOk()->assertJsonPath('state', 'incomplete')
        ->assertJsonCount(1, 'confirmed_skills')->assertJsonPath('confirmed_skills.0.skill_name', 'Git');

    $path = DB::table('career_paths')->insertGetId(['name' => 'Web Development'], 'path_id');
    $this->putJson('/api/career-selection', ['path_id' => $path])->assertOk();
    $this->getJson($summary)->assertOk()->assertJsonPath('state', 'chosen')
        ->assertJsonPath('selected_pathway.path_id', $path)->assertJsonPath('progress', null);

    $roadmap = DB::table('roadmaps')->insertGetId([
        'user_id' => $student->getKey(), 'path_id' => $path, 'roadmap_type' => 'personalized',
    ], 'roadmap_id');
    $project = [
        'title' => 'Build a Reusable Profile Card',
        'description' => 'Create a reusable profile card using JSX, components, and props.',
        'requiredConcepts' => ['JSX', 'Components', 'Props'],
    ];
    $item = DB::table('roadmap_items')->insertGetId([
        'roadmap_id' => $roadmap, 'skill_id' => $react, 'title' => 'React', 'order_index' => 1,
        'learning_content' => json_encode(['suggestedProject' => $project], JSON_THROW_ON_ERROR),
    ], 'item_id');
    $active = $this->getJson($summary)->assertOk()->assertJsonPath('state', 'active')
        ->assertJsonPath('progress.progress_percent', 0)->assertJsonPath('progress.next_activity.item_id', $item)
        ->assertJsonPath('progress.suggested_project.requiredConcepts', ['JSX', 'Components', 'Props'])->json();
    $this->getJson($progress)->assertOk()->assertExactJson(['progress' => $active['progress']]);

    $description = 'ProfileCard is a component that renders <h2>{name}</h2> in JSX and receives name through props.';
    $work = DB::table('practical_works')->insertGetId([
        'user_id' => $student->getKey(), 'title' => 'Profile Card', 'work_type' => 'project', 'description' => $description,
    ], 'work_id');
    config(['services.gemini.key' => 'test', 'services.gemini.model' => 'test']);
    $providerReply = fn (array $evidence) => ['candidates' => [['content' => [
        'parts' => [['text' => json_encode(['evidence' => $evidence], JSON_THROW_ON_ERROR)]],
    ]]]];
    $evidence = array_map(fn ($concept) => ['concept' => $concept, 'quote' => $description], $project['requiredConcepts']);
    Http::fakeSequence()->push($providerReply([]))->push($providerReply($evidence));
    $this->postJson("/api/roadmap-items/$item/complete", ['work_id' => $work])->assertOk()->assertJsonPath('completed', false);
    $this->getJson($summary)->assertExactJson($active);
    $this->postJson("/api/roadmap-items/$item/complete", ['work_id' => $work])->assertOk()->assertJsonPath('completed', true);
    $after = $this->getJson($summary)->assertOk()->assertJsonPath('progress.progress_percent', 100)
        ->assertJsonPath('progress.next_activity', null)->assertJsonPath('progress.suggested_project', null)->json();
    $this->getJson($summary)->assertExactJson($after);
    $this->getJson($progress)->assertExactJson(['progress' => $after['progress']]);

    $otherPath = DB::table('career_paths')->insertGetId(['name' => 'Data Analytics'], 'path_id');
    $this->putJson('/api/career-selection', ['path_id' => $otherPath])->assertOk();
    $this->getJson($summary)->assertJsonPath('state', 'chosen')
        ->assertJsonPath('selected_pathway.path_id', $otherPath)->assertJsonPath('progress', null)
        ->assertJsonPath('completedActivities.0.item_id', $item);
});

it('requires a valid token and scopes profile, skills, selection and roadmap to its owner', function () {
    $owner = User::factory()->create(['email' => 'owner@example.test']);
    $viewer = User::factory()->create(['email' => 'viewer@example.test']);
    $path = DB::table('career_paths')->insertGetId(['name' => 'Network Engineering'], 'path_id');
    $skill = DB::table('skills')->insertGetId(['skill_name' => 'Private dashboard skill', 'category' => 'Technical'], 'skill_id');
    DB::table('student_skills')->insert(['user_id' => $owner->getKey(), 'skill_id' => $skill, 'confirmed_at' => now()]);
    DB::table('career_selections')->insert(['user_id' => $owner->getKey(), 'path_id' => $path, 'is_current' => true]);
    DB::table('roadmaps')->insert(['user_id' => $owner->getKey(), 'path_id' => $path, 'roadmap_type' => 'foundational']);
    $token = $viewer->createToken('dashboard-test')->plainTextToken;

    foreach (['summary', 'progress'] as $endpoint) {
        $url = '/api/dashboard/'.$endpoint;
        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, ['Authorization' => 'Bearer invalid-token'])->assertUnauthorized();
        $response = $this->getJson($url.'?user_id='.$owner->getKey(), ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('progress', null)->assertDontSee('owner@example.test')
            ->assertDontSee('Private dashboard skill');
        if ($endpoint === 'summary') {
            $response->assertJsonPath('profile.email', 'viewer@example.test')->assertJsonPath('selected_pathway', null)
                ->assertJsonCount(0, 'confirmed_skills');
        }
        app('auth')->forgetGuards();
    }

    $authorization = ['Authorization' => 'Bearer '.$token];
    $this->putJson('/api/career-selection', ['path_id' => $path], $authorization)->assertOk();
    $this->getJson('/api/dashboard/summary', $authorization)->assertOk()
        ->assertJsonPath('state', 'chosen')->assertJsonPath('progress', null);
    $this->getJson('/api/dashboard/progress', $authorization)->assertOk()->assertJsonPath('progress', null);
});

it('includes carried progress and only offers a project for the immediate available activity', function () {
    $student = User::factory()->create();
    Sanctum::actingAs($student);
    $path = DB::table('career_paths')->insertGetId(['name' => 'Web Development'], 'path_id');
    DB::table('career_selections')->insert(['user_id' => $student->getKey(), 'path_id' => $path, 'is_current' => true]);
    $old = DB::table('roadmaps')->insertGetId([
        'user_id' => $student->getKey(), 'path_id' => $path, 'roadmap_type' => 'foundational', 'status' => 'old',
    ], 'roadmap_id');
    $skill = DB::table('skills')->insertGetId(['skill_name' => 'HTML', 'category' => 'Technical'], 'skill_id');
    $carried = DB::table('roadmap_items')->insertGetId([
        'roadmap_id' => $old, 'skill_id' => $skill, 'title' => 'HTML', 'order_index' => 1, 'status' => 'completed',
    ], 'item_id');
    $active = DB::table('roadmaps')->insertGetId([
        'user_id' => $student->getKey(), 'path_id' => $path, 'roadmap_type' => 'personalized', 'version_no' => 2,
        'carried_items' => json_encode([$carried], JSON_THROW_ON_ERROR),
    ], 'roadmap_id');
    $next = DB::table('roadmap_items')->insertGetId([
        'roadmap_id' => $active, 'skill_id' => $skill, 'title' => 'Next activity', 'order_index' => 1,
    ], 'item_id');
    DB::table('roadmap_items')->insert([
        'roadmap_id' => $active, 'skill_id' => $skill, 'title' => 'Later activity', 'order_index' => 2,
        'learning_content' => '{"suggestedProject":{"title":"Later project","description":"Apply HTML.","requiredConcepts":["Tags"]}}',
    ]);
    $this->getJson('/api/dashboard/progress')->assertOk()
        ->assertJsonPath('progress.total_activities', 3)->assertJsonPath('progress.completed_activities', 1)
        ->assertJsonPath('progress.progress_percent', 33)->assertJsonPath('progress.next_activity.item_id', $next)
        ->assertJsonPath('progress.suggested_project', null);
    $this->getJson('/api/roadmaps/current')->assertOk()->assertJsonPath('roadmap.progress_percent', 33)
        ->assertJsonPath('roadmap.next_item_id', $next);
});
