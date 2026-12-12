<?php

use Database\Seeders\CareerSkillProfileSeeder;
use Database\Seeders\InterestQuestionnaireSeeder;
use Database\Seeders\RoadmapSkillSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Only the shared reference catalogue is seeded. Every student action uses an API.
    $names = ['Web Development', 'Mobile Application Development', 'Network Engineering', 'AI & Machine Learning', 'Cybersecurity', 'Data Analytics'];
    DB::table('career_paths')->insert(array_map(fn ($name) => ['name' => $name], $names));
    $this->seed([CareerSkillProfileSeeder::class, RoadmapSkillSeeder::class, InterestQuestionnaireSeeder::class]);
    $this->credentials = ['email' => 'journey@example.test', 'password' => 'TestOnly-Naqlah-123'];
    $token = $this->postJson('/api/register', $this->credentials + [
        'full_name' => 'Integration Student', 'academic_major' => 'Other',
        'password_confirmation' => $this->credentials['password'],
    ])->assertCreated()->json('token');
    $this->withToken($token);
    $this->getJson('/api/profile')->assertOk()->assertJsonPath('user.academic_major', 'Other');
    $this->paths = collect($this->getJson('/api/career-paths')->assertOk()->json('careers'))->pluck('path_id', 'name');
});

it('uses real CV extraction, confirms Python and updates the matching career gap', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->createWithContent('student.txt', "Technical Skills:\nPython");
    $result = $this->post('/api/skill-extraction/cv', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.candidates.0.skill_name', 'python')->assertJsonPath('data.candidates.0.state', 'extracted');
    $this->getJson('/api/career-matches')->assertOk()->assertJsonPath('confirmed_skill_count', 0);
    $id = $result->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$id/confirm")->assertOk();
    $matches = $this->getJson('/api/career-matches')->assertOk()->assertJsonPath('ranking_basis', 'skill_match')
        ->assertJsonPath('confirmed_skill_count', 1)->json('careers');
    $path = collect($matches)->firstWhere('name', 'AI & Machine Learning');
    expect(array_column($path['gap']['matched'], 'skill_name'))->toBe(['python'])
        ->and(array_column($path['gap']['missing'], 'skill_name'))->not->toContain('python')
        ->and((float) $path['skill_match'])->toEqual(round(100 / count($path['gap']['required']), 2));
    $this->putJson('/api/career-selection', ['path_id' => $path['path_id']])->assertOk();
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', $path['path_id']);
});

it('keeps course-only SQL foundational until practical evidence is confirmed', function () {
    $this->postJson('/api/skill-extraction/course', ['title' => 'Database course', 'concepts' => 'SQL'])
        ->assertOk()->assertJsonPath('data.candidates.0.state', 'course_covered');
    $data = $this->paths['Data Analytics'];
    $this->getJson("/api/career-paths/$data")->assertOk()->assertJsonPath('career.gap.state', 'foundational')
        ->assertJsonPath('career.skill_match', null);
    $work = $this->postJson('/api/practical-works', ['title' => 'Sales totals', 'work_type' => 'lab', 'concepts' => ['SQL']])
        ->assertCreated()->json('project.work_id');
    $candidate = $this->postJson('/api/skill-extraction/practical-work', ['source_id' => $work])
        ->assertOk()->assertJsonPath('data.candidates.0.skill_name', 'sql')->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$candidate/confirm")->assertOk();
    $this->getJson("/api/career-paths/$data")->assertOk()->assertJsonPath('career.gap.matched.0.skill_name', 'sql');
});

it('ranks by interest only after submission and restores the changed path after login', function () {
    $questions = $this->getJson('/api/interest-questions')->assertOk()->json('questions');
    $answers = array_map(fn ($q) => ['question_id' => $q['question_id'], 'type' => 'rating',
        'rating' => $q['path_id'] === $this->paths['Web Development'] ? 5 : 1], $questions);
    $this->putJson('/api/interest-answers', ['answers' => array_slice($answers, 0, 2)])->assertOk();
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', null);
    $this->putJson('/api/interest-answers', ['answers' => $answers, 'final' => true])->assertOk();
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', 'interest_match')
        ->assertJsonPath('careers.0.path_id', $this->paths['Web Development']);
    foreach (['Web Development', 'Data Analytics'] as $name) {
        $this->putJson('/api/career-selection', ['path_id' => $this->paths[$name]])->assertOk();
    }
    $this->postJson('/api/logout')->assertOk();
    Auth::forgetGuards();
    $this->getJson('/api/profile')->assertUnauthorized();
    $token = $this->postJson('/api/login', $this->credentials)->assertOk()->json('token');
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/career-selection')->assertJsonPath('selected_path_id', $this->paths['Data Analytics']);
});

it('generates a real Gemini plan, assesses work, adapts and reloads completed progress', function () {
    $cv = $this->postJson('/api/skill-extraction/cv', ['sections' => ['technical_skills' => 'Python']])
        ->assertOk()->assertJsonPath('data.candidates.0.state', 'extracted')->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$cv/confirm")->assertOk();
    $this->getJson('/api/career-matches')->assertOk()->assertJsonPath('ranking_basis', 'skill_match');
    $path = ['path_id' => $this->paths['Data Analytics']];
    $this->putJson('/api/career-selection', $path)->assertOk();
    $plan = $this->postJson('/api/roadmaps/generate', $path)->assertCreated()->json('roadmap');
    $first = $plan['mainSkills'][0];
    expect($first['title'])->toBe('sql');
    $description = getenv('NAQLAH_SQL_PROJECT_EVIDENCE') ?: 'Sales analysis in SQLite: CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, total REAL); SELECT c.region, SUM(o.total) AS revenue FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.total > 0 GROUP BY c.region HAVING SUM(o.total) > 100 ORDER BY revenue DESC; I grouped paid orders by region to compare total sales and excluded returns before summing.';
    $work = $this->postJson('/api/practical-works', ['title' => 'Regional sales analysis', 'work_type' => 'project', 'description' => $description])
        ->assertCreated()->json('project.work_id');
    $this->postJson('/api/roadmap-items/'.$first['item_id'].'/complete', ['work_id' => $work])
        ->assertOk()->assertJsonPath('completed', true)->assertJsonPath('missingConcepts', []);
    $next = $plan['mainSkills'][1];
    $candidate = $this->postJson('/api/skill-extraction/cv', ['sections' => ['technical_skills' => $next['title']]])
        ->assertOk()->assertJsonPath('data.candidates.0.skill_name', $next['title'])->json('data.candidates.0.candidate_id');
    $this->postJson("/api/student-skills/candidates/$candidate/confirm")->assertOk();
    $adapted = $this->postJson('/api/roadmaps/adapt', $path)->assertCreated()->json('roadmap');
    expect($adapted['version_no'])->toBeGreaterThan($plan['version_no'])
        ->and($adapted['carried_items'])->toContain($first['item_id']);
    $this->postJson('/api/logout')->assertOk();
    Auth::forgetGuards();
    $token = $this->postJson('/api/login', $this->credentials)->assertOk()->json('token');
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/roadmaps/current')->assertOk()
        ->assertJsonPath('roadmap.roadmap_id', $adapted['roadmap_id'])
        ->assertJsonPath('roadmap.completedActivities.0.item_id', $first['item_id'])
        ->assertJsonPath('roadmap.completedActivities.0.status', 'completed');
    $this->getJson('/api/dashboard/progress')->assertOk()->assertJsonPath('progress.completed_activities', 1)
        ->assertJsonPath('progress.progress_percent', $adapted['progress_percent']);
})->skip(fn () => getenv('NAQLAH_LIVE_GEMINI') !== '1', 'Set NAQLAH_LIVE_GEMINI=1 and configure Gemini to run real generation and assessment.');

it('keeps two registered students’ selections and confirmed profiles separate', function () {
    $this->putJson('/api/career-selection', ['path_id' => $this->paths['Web Development']])->assertOk();
    $this->postJson('/api/student-skills/confirmed', ['skill_name' => 'HTML'])->assertOk();
    $this->postJson('/api/logout')->assertOk();
    Auth::forgetGuards();
    $second = $this->postJson('/api/register', [
        'full_name' => 'Second Student', 'email' => 'second@example.test',
        'password' => 'AnotherTest123', 'password_confirmation' => 'AnotherTest123',
    ])->assertCreated()->json('token');
    $this->withToken($second)->getJson('/api/student-skills/confirmed')->assertExactJson(['data' => []]);
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', null);
    $this->putJson('/api/career-selection', ['path_id' => $this->paths['Data Analytics']])->assertOk();
    $this->postJson('/api/logout')->assertOk();
    Auth::forgetGuards();
    $token = $this->postJson('/api/login', $this->credentials)->assertOk()->json('token');
    $this->withToken($token)->getJson('/api/student-skills/confirmed')->assertJsonPath('data.0.skill_name', 'html');
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', $this->paths['Web Development']);
});

it('preserves saved skills and path when extraction and roadmap providers are unavailable', function () {
    $path = ['path_id' => $this->paths['Data Analytics']];
    $this->putJson('/api/career-selection', $path)->assertOk();
    $this->postJson('/api/student-skills/confirmed', ['skill_name' => 'SQL'])->assertOk();
    config(['skill-extraction.python' => '/nonexistent/naqlah-test-python', 'services.gemini.key' => null]);
    $this->postJson('/api/skill-extraction/cv', ['text' => 'Technical Skills: Python'])->assertStatus(503);
    $this->postJson('/api/roadmaps/generate', $path)->assertStatus(503);
    $this->getJson('/api/student-skills/confirmed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.skill_name', 'sql');
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', $path['path_id']);
    $this->getJson('/api/roadmaps/current')->assertNotFound();
});
