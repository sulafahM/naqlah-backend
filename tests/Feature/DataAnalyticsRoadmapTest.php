<?php

use App\Models\User;
use App\Services\RoadmapGenerator;
use App\Services\RoadmapProgress;
use Database\Seeders\CareerSkillProfileSeeder;
use Database\Seeders\RoadmapSkillSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

function providerSkills(array $items): array
{
    $content = [];
    foreach (array_reverse($items) as $item) {
        $title = $item['title'];
        unset($item['title'], $item['order']);
        $content[$title] = $item;
    }

    return $content;
}

beforeEach(function () {
    config(['services.gemini.key' => 'test', 'services.gemini.model' => 'test']);
    Http::preventStrayRequests();
    $this->user = User::create(['full_name' => 'Student', 'email' => 'pilot@example.test', 'password_hash' => 'unused']);
    Sanctum::actingAs($this->user);
    $this->path = DB::table('career_paths')->insertGetId(['name' => 'Data Analytics', 'profile_version' => 'v0.2.0-draft.2'], 'path_id');
    $this->skills = [];
    foreach (['sql', 'excel', 'data cleaning', 'requirements gathering', 'data validation', 'descriptive analytics', 'data visualization'] as $name) {
        $id = DB::table('skills')->insertGetId(['skill_name' => $name, 'category' => 'Technical'], 'skill_id');
        DB::table('career_path_skills')->insert(['path_id' => $this->path, 'skill_id' => $id]);
        $this->skills[$name] = $id;
    }
});

it('saves the ordered pilot roadmap and reuses it on retry', function (bool $personalized) {
    $names = array_keys($this->skills);
    if ($personalized) {
        DB::table('student_skills')->insert(['user_id' => $this->user->getKey(), 'skill_id' => $this->skills['sql'], 'confirmed_at' => now()]);
        array_shift($names);
    }
    $template = json_decode(file_get_contents(base_path('tests/Fixtures/react-roadmap.json')), true)['mainSkills'][0];
    $items = [];
    foreach ($names as $i => $name) {
        $items[] = array_merge($template, ['title' => $name, 'order' => $i + 1]);
    }
    Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(providerSkills($items))]]]]]])]);
    $saved = $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertCreated()
        ->assertJsonPath('roadmap.roadmap_type', $personalized ? 'personalized' : 'foundational')->json();
    expect(array_column($saved['roadmap']['mainSkills'], 'title'))->toBe($names);
    $this->getJson('/api/roadmaps/current')->assertExactJson($saved);
    $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertOk()->assertExactJson($saved);
    Http::assertSent(fn ($request) => $request['generationConfig']['responseJsonSchema']['required'] === $names);
    Http::assertSentCount(1);
})->with([false, true]);

it('rejects a failed or malformed response before saving', function (bool $invalid) {
    Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{']]]]]], $invalid ? 200 : 503)]);
    $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertStatus(502);
    $this->assertDatabaseCount('roadmaps', 0);
})->with([false, true]);

it('skips generation when every skill is confirmed', function () {
    foreach ($this->skills as $id) {
        DB::table('student_skills')->insert(['user_id' => $this->user->getKey(), 'skill_id' => $id, 'confirmed_at' => now()]);
    }
    $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertOk()->assertJsonPath('state', 'all_skills_confirmed');
    Http::assertNothingSent();
});

it('keeps the original completed SQL project after failed and successful adaptation and reload', function () {
    $payload = function (array $skills) {
        $items = [];
        foreach (array_values($skills) as $i => $name) {
            $items[] = ['title' => $name, 'order' => $i + 1, 'concepts' => [['conceptName' => 'Basics', 'order' => 1]],
                'resources' => [['title' => 'Guide', 'url' => 'https://example.org/guide', 'resourceType' => 'article']],
                'suggestedProject' => ['title' => 'Intro to '.strtoupper($name), 'description' => 'Practice the basics.', 'requiredConcepts' => ['Basics']]];
        }

        return ['candidates' => [['content' => ['parts' => [['text' => json_encode(providerSkills($items))]]]]]];
    };
    $names = array_keys($this->skills);
    Http::fakeSequence()->push($payload($names))->pushStatus(503)->push($payload(array_slice($names, 2)));
    $body = ['path_id' => $this->path];
    $saved = $this->postJson('/api/roadmaps/generate', $body)->assertCreated()->json('roadmap');
    $item = $saved['mainSkills'][0]['item_id'];
    $progress = app(RoadmapProgress::class);
    expect($progress->recordAnalysis($this->user->getKey(), $item, []))->toBeFalse();
    expect($progress->recordAnalysis($this->user->getKey(), $item, ['Basics']))->toBeTrue();
    DB::table('student_skills')->insert(['user_id' => $this->user->getKey(), 'skill_id' => $this->skills['excel'], 'confirmed_at' => now()]);
    $this->postJson('/api/roadmaps/adapt', $body)->assertStatus(502);
    $this->getJson('/api/roadmaps/current')->assertJsonPath('roadmap.roadmap_id', $saved['roadmap_id'])->assertJsonPath('roadmap.mainSkills.0.status', 'completed');
    $adapted = $this->postJson('/api/roadmaps/adapt', $body)->assertCreated()->assertJsonCount(5, 'roadmap.mainSkills')
        ->assertJsonPath('roadmap.version_no', 2)->assertJsonPath('roadmap.completedActivities.0.item_id', $item)
        ->assertJsonPath('roadmap.completedActivities.0.suggestedProject.title', 'Intro to SQL')
        ->assertJsonPath('roadmap.completedActivities.0.status', 'completed')->json();
    $this->getJson('/api/roadmaps/current')->assertExactJson($adapted);
    $this->postJson('/api/roadmaps/adapt', $body)->assertOk()->assertExactJson($adapted);
    Http::assertSentCount(3);
});

it('analyzes owned submitted work, retries missing evidence and preserves history on a pathway switch', function () {
    $paths = ['Web Development', 'Mobile Application Development', 'Network Engineering', 'AI & Machine Learning', 'Cybersecurity', 'Data Analytics'];
    foreach ($paths as $path) {
        DB::table('career_paths')->insertOrIgnore(['name' => $path]);
    }
    $this->seed(CareerSkillProfileSeeder::class);
    $this->seed(RoadmapSkillSeeder::class);
    $generator = app(RoadmapGenerator::class);
    foreach ($paths as $path) {
        $id = DB::table('career_paths')->where('name', $path)->value('path_id');
        $profile = $generator->inputs($id, $this->user->getKey());
        expect($profile['targets'])->not->toBeEmpty();
    }
    $web = DB::table('career_paths')->where('name', 'Web Development')->value('path_id');
    $plan = function ($id) use ($generator) {
        $rows = [];
        foreach ($generator->inputs($id, $this->user->getKey())['targets'] as $i => $skill) {
            $rows[] = ['title' => $skill['title'], 'order' => $i + 1, 'concepts' => [['conceptName' => 'Filtering', 'order' => 1]],
                'resources' => [['title' => 'Guide', 'resourceType' => 'article', 'url' => 'https://example.org/lesson']],
                'suggestedProject' => ['title' => 'Sample project', 'description' => 'Implement a filter', 'requiredConcepts' => ['Filtering']]];
        }

        return providerSkills($rows);
    };
    $reply = fn ($result) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($result)]]]]]];
    Http::fakeSequence()->push($reply($plan($this->path)))->push($reply(['evidence' => []]))
        ->push($reply(['evidence' => [['concept' => 'Filtering', 'quote' => 'WHERE price > 10']]]))->push($reply($plan($web)));
    $first = $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertCreated()->json('roadmap.next_item_id');
    $work = DB::table('practical_works')->insertGetId(['user_id' => $this->user->getKey(), 'work_type' => 'project', 'title' => 'SQL example', 'description' => 'SELECT price FROM sales WHERE price > 10'], 'work_id');
    $url = "/api/roadmap-items/$first/complete";
    $this->postJson($url, ['work_id' => $work])->assertOk()->assertJsonPath('completed', false);
    $this->postJson($url, ['work_id' => $work])->assertOk()->assertJsonPath('completed', true);
    $this->postJson($url, ['work_id' => $work])->assertOk()->assertJsonPath('completed', true);
    $this->postJson('/api/roadmaps/adapt', ['path_id' => $web])->assertCreated()->assertJsonPath('roadmap.progress_percent', 0)
        ->assertJsonPath('roadmap.completedActivities.0.item_id', $first);
    $this->getJson('/api/roadmaps/current')->assertOk()->assertJsonPath('roadmap.path_id', $web);
    $this->assertDatabaseCount('roadmap_project_reviews', 2);
    Http::assertSentCount(4);
});

it('leaves the database alone after a provider connection failure', function () {
    Http::fake(fn () => throw new ConnectionException('Timed out'));
    $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertStatus(503);
    $this->assertDatabaseCount('roadmaps', 0);
});

it('requires authentication and isolates another student’s project and roadmap', function () {
    $other = User::create(['full_name' => 'Other', 'email' => 'other@example.test', 'password_hash' => 'unused']);
    $work = DB::table('practical_works')->insertGetId(['user_id' => $other->getKey(), 'work_type' => 'project', 'title' => 'Other'], 'work_id');
    $this->postJson('/api/roadmap-items/1/complete', ['work_id' => $work])->assertNotFound();
    $this->getJson('/api/roadmaps/current')->assertNotFound();
    app('auth')->forgetGuards();
    foreach (['generate', 'adapt'] as $operation) {
        $this->postJson('/api/roadmaps/'.$operation, ['path_id' => $this->path])->assertUnauthorized();
    }
    $this->getJson('/api/roadmaps/current')->assertUnauthorized();
    $this->postJson('/api/roadmap-items/1/complete', ['work_id' => $work])->assertUnauthorized();
});

it('generates and saves a validated roadmap using the fallback after primary overload', function () {
    config(['services.gemini.fallback_model' => 'backup']);
    $names = array_keys($this->skills);
    $template = json_decode(file_get_contents(base_path('tests/Fixtures/react-roadmap.json')), true)['mainSkills'][0];
    $items = [];
    foreach ($names as $i => $name) {
        $items[] = array_merge($template, ['title' => $name, 'order' => $i + 1]);
    }
    Http::fake([
        '*/models/test:generateContent' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
        '*/models/backup:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(providerSkills($items))]]]]]]),
    ]);
    $saved = $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertCreated()->json();
    $this->getJson('/api/roadmaps/current')->assertExactJson($saved);
    Http::assertSentCount(2);
    $requests = Http::recorded();
    expect($requests[0][0]->data())->toBe($requests[1][0]->data());
    $this->assertDatabaseCount('roadmaps', 1);
});

it('stops on a non-transient provider error even with a backup configured', function () {
    config(['services.gemini.fallback_model' => 'backup']);
    Http::fake(['*' => Http::response([], 400)]);
    $this->postJson('/api/roadmaps/generate', ['path_id' => $this->path])->assertStatus(502);
    Http::assertSentCount(1);
    $this->assertDatabaseCount('roadmaps', 0);
});

it('adapts Web v2 to Mobile while keeping HTML in dashboard history', function () {
    $web = DB::table('career_paths')->insertGetId(['name' => 'Web Development'], 'path_id');
    $mobile = DB::table('career_paths')->insertGetId(['name' => 'Mobile Application Development'], 'path_id');
    foreach (['Cybersecurity', 'Network Engineering', 'AI & Machine Learning'] as $name) {
        DB::table('career_paths')->insert(['name' => $name]);
    }
    $this->seed(CareerSkillProfileSeeder::class);
    $this->seed(RoadmapSkillSeeder::class);
    $user = $this->user->getKey();
    $original = DB::table('roadmaps')->insertGetId(['user_id' => $user, 'path_id' => $web,
        'roadmap_type' => 'foundational', 'status' => 'old'], 'roadmap_id');
    $html = DB::table('roadmap_items')->insertGetId(['roadmap_id' => $original,
        'skill_id' => DB::table('skills')->where('skill_name', 'html')->value('skill_id'),
        'title' => 'html', 'order_index' => 1, 'status' => 'completed'], 'item_id');
    $webV2 = DB::table('roadmaps')->insertGetId(['user_id' => $user, 'path_id' => $web,
        'roadmap_type' => 'personalized', 'version_no' => 2, 'carried_items' => json_encode([$html])], 'roadmap_id');
    $this->postJson('/api/student-skills/confirmed', ['skill_name' => 'responsive design'])->assertOk();
    $this->putJson('/api/career-selection', ['path_id' => $mobile])->assertOk();
    $this->getJson('/api/dashboard/summary')->assertJsonPath('state', 'chosen')->assertJsonPath('progress', null)
        ->assertJsonPath('completedActivities.0.item_id', $html);
    $titles = array_column(app(RoadmapGenerator::class)->inputs($mobile, $user)['targets'], 'title');
    $template = json_decode(file_get_contents(base_path('tests/Fixtures/react-roadmap.json')), true)['mainSkills'][0];
    $skills = providerSkills(array_map(fn ($title) => array_merge($template, ['title' => $title]), $titles));
    $reply = fn ($content) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($content)]]]]]];
    $missing = $skills;
    array_pop($missing);
    Http::fakeSequence()->push($reply($missing))->push($reply($skills));
    $this->postJson('/api/roadmaps/adapt', ['path_id' => $mobile])->assertStatus(502);
    $this->getJson('/api/roadmaps/current')->assertJsonPath('roadmap.roadmap_id', $webV2);
    $plan = $this->postJson('/api/roadmaps/adapt', ['path_id' => $mobile])->assertCreated()
        ->assertJsonPath('roadmap.path_id', $mobile)->assertJsonPath('roadmap.version_no', 3)
        ->assertJsonPath('roadmap.progress_percent', 0)->json('roadmap');
    expect(array_column($plan['mainSkills'], 'title'))->toBe($titles);
    $this->getJson('/api/dashboard/summary')->assertJsonPath('state', 'active')
        ->assertJsonPath('completedActivities', $plan['completedActivities'])
        ->assertJsonPath('completedActivities.0.item_id', $html);
    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/dashboard/summary')->assertJsonPath('completedActivities', []);
});
