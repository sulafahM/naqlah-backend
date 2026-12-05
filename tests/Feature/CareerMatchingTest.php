<?php

use App\Models\User;
use Database\Seeders\SprintTwoMatchingDemoSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(SprintTwoMatchingDemoSeeder::class);
    $this->student = User::create([
        'full_name' => 'Demo Student', 'email' => 'matching@example.test', 'password_hash' => 'unused',
    ]);
    $this->web = DB::table('career_paths')->where('name', 'Demo Web')->value('path_id');
    $this->data = DB::table('career_paths')->where('name', 'Demo Data')->value('path_id');
    $this->systems = DB::table('career_paths')->where('name', 'Demo Systems')->value('path_id');
    $this->html = DB::table('skills')->where('skill_name', 'demo_html')->value('skill_id');
    $this->sql = DB::table('skills')->where('skill_name', 'demo_sql')->value('skill_id');
    $this->webQuestions = DB::table('interest_questions')->where('path_id', $this->web)->orderBy('question_id')->pluck('question_id');
    $this->dataQuestion = DB::table('interest_questions')->where('path_id', $this->data)->orderBy('question_id')->value('question_id');
});

it('protects personalized endpoints and rejects unknown pathways', function () {
    $this->getJson('/api/career-matches')->assertUnauthorized();
    Sanctum::actingAs($this->student);
    $this->getJson('/api/career-paths/999999')->assertNotFound();
    $this->getJson('/api/career-paths/99999999999999999999999')->assertNotFound();
    $this->putJson('/api/career-selection', ['path_id' => 999999])->assertNotFound();
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', null);
});

it('returns a foundational state and no ranking with no confirmed skills or valid ratings', function () {
    Sanctum::actingAs($this->student);
    DB::table('student_skills')->insert(['user_id' => $this->student->getKey(), 'skill_id' => $this->html]);
    $this->putJson('/api/interest-answers', ['answers' => [
        ['question_id' => $this->webQuestions[0], 'type' => 'do_not_understand'],
    ]])->assertOk()->assertJsonPath('answers.0.type', 'do_not_understand');
    $this->getJson('/api/career-matches')->assertOk()
        ->assertJsonPath('ranking_basis', null)
        ->assertJsonPath('confirmed_skill_count', 0)
        ->assertJsonPath('careers.0.skill_match', null)
        ->assertJsonPath('careers.0.interest_match', null)
        ->assertJsonPath('careers.0.gap.state', 'foundational')
        ->assertJsonCount(2, 'careers.0.gap.foundational_skills')
        ->assertJsonMissingPath('careers.0.gap.missing');
});

it('switches from interest to skill ranking and recalculates changed confirmations', function () {
    Sanctum::actingAs($this->student);
    $answers = DB::table('interest_questions')->pluck('question_id')->map(fn ($id) => match ($id) {
        $this->webQuestions[0] => ['question_id' => $id, 'type' => 'rating', 'rating' => 3],
        $this->dataQuestion => ['question_id' => $id, 'type' => 'rating', 'rating' => 5],
        default => ['question_id' => $id, 'type' => 'do_not_understand'],
    })->all();
    $this->putJson('/api/interest-answers', ['answers' => $answers, 'final' => true])->assertOk();
    $this->getJson('/api/career-matches')->assertOk()
        ->assertJsonPath('ranking_basis', 'interest_match')
        ->assertJsonPath('careers.0.path_id', $this->data)
        ->assertJsonPath('careers.0.interest_match', 100)
        ->assertJsonPath('careers.1.interest_match', 50)
        ->assertJsonPath('careers.1.valid_interest_answers', 1)
        ->assertJsonPath('careers.2.interest_match', null);

    DB::table('student_skills')->insert([
        'user_id' => $this->student->getKey(), 'skill_id' => $this->html, 'confirmed_at' => now(),
    ]);
    $this->getJson('/api/career-matches')->assertOk()
        ->assertJsonPath('ranking_basis', 'skill_match')
        ->assertJsonPath('careers.0.path_id', $this->web)
        ->assertJsonPath('careers.0.skill_match', 33.33)
        ->assertJsonPath('careers.0.interest_match', 50)
        ->assertJsonCount(3, 'careers.0.gap.required')
        ->assertJsonCount(1, 'careers.0.gap.matched')
        ->assertJsonCount(2, 'careers.0.gap.missing')
        ->assertJsonPath('careers.1.skill_match', 0)
        ->assertJsonPath('careers.2.skill_match', null)
        ->assertJsonPath('careers.2.gap.state', 'requirements_unavailable');

    DB::table('student_skills')->where('user_id', $this->student->getKey())->update(['skill_id' => $this->sql]);
    $this->getJson('/api/career-matches')->assertOk()
        ->assertJsonPath('careers.0.path_id', $this->data)
        ->assertJsonPath('careers.0.skill_match', 50);
    $this->getJson("/api/career-paths/{$this->web}")->assertOk()
        ->assertJsonPath('career.skill_match', 0)
        ->assertJsonCount(3, 'career.gap.missing');
});

it('validates the whole batch and supports rating endpoints and partial updates', function () {
    Sanctum::actingAs($this->student);
    $valid = ['question_id' => $this->webQuestions[0], 'type' => 'rating', 'rating' => 1];
    foreach ([
        [...$valid, 'rating' => 6],
        [...$valid, 'rating' => true],
        [...$valid, 'rating' => 2.5],
        [...$valid, 'rating' => 0],
        [...$valid, 'rating' => null],
        [...$valid, 'type' => 'do_not_understand'],
        [...$valid, 'question_id' => 999999],
        $valid,
    ] as $invalid) {
        $this->putJson('/api/interest-answers', ['answers' => [$valid, $invalid]])->assertUnprocessable();
    }
    $this->getJson('/api/interest-answers')->assertExactJson(['answers' => []]);
    $this->putJson('/api/interest-answers', ['answers' => [$valid]])->assertOk();
    $this->getJson("/api/career-paths/{$this->web}")->assertJsonPath('career.interest_match', null);
    $this->putJson('/api/interest-answers', ['answers' => [
        ['question_id' => $this->webQuestions[1], 'type' => 'rating', 'rating' => 4],
    ]])->assertOk()->assertJsonCount(2, 'answers');
    $this->getJson("/api/career-paths/{$this->web}")->assertJsonPath('career.interest_match', null);
    $this->putJson('/api/interest-answers', ['answers' => [
        ['question_id' => $this->webQuestions[0], 'type' => 'do_not_understand'],
    ]])->assertOk()->assertJsonPath('answers.0.rating', null);
    $this->getJson("/api/career-paths/{$this->web}")->assertJsonPath('career.interest_match', null);
});

it('persists one current selection per student and isolates saved answers', function () {
    Sanctum::actingAs($this->student);
    foreach ([$this->web, $this->web, $this->data] as $pathId) {
        $this->putJson('/api/career-selection', ['path_id' => $pathId])
            ->assertOk()->assertJsonPath('selected_path_id', $pathId);
    }
    $this->assertDatabaseCount('career_selections', 2);
    $this->assertDatabaseHas('career_selections', ['path_id' => $this->web, 'is_current' => false]);
    $this->getJson('/api/career-matches')->assertJsonPath('selected_path_id', $this->data);
    $this->putJson('/api/interest-answers', ['answers' => [
        ['question_id' => $this->webQuestions[0], 'type' => 'rating', 'rating' => 5],
    ]])->assertOk();
    Sanctum::actingAs(User::create([
        'full_name' => 'Other Student', 'email' => 'other-matching@example.test', 'password_hash' => 'unused',
    ]));
    $this->getJson('/api/career-selection')->assertJsonPath('selected_path_id', null);
    $this->getJson('/api/interest-answers')->assertExactJson(['answers' => []]);
});

it('reproduces the matching example in the team test plan', function () {
    Sanctum::actingAs($this->student);
    foreach (['Python', 'SQL', 'Git', 'Linux'] as $name) {
        $id = DB::table('skills')->insertGetId(['skill_name' => $name, 'category' => 'Demo'], 'skill_id');
        DB::table('career_path_skills')->insert(['path_id' => $this->systems, 'skill_id' => $id]);
        if (in_array($name, ['Python', 'SQL'], true)) {
            DB::table('student_skills')->insert([
                'user_id' => $this->student->getKey(), 'skill_id' => $id, 'confirmed_at' => now(),
            ]);
        }
    }
    $this->getJson("/api/career-paths/{$this->systems}")->assertOk()
        ->assertJsonPath('career.skill_match', 50)
        ->assertJsonPath('career.gap.missing.0.skill_name', 'Git')
        ->assertJsonPath('career.gap.missing.1.skill_name', 'Linux');
});

it('gives zero for unrelated skills, handles ties, and reports full coverage', function () {
    Sanctum::actingAs($this->student);
    $unrelated = DB::table('skills')->insertGetId(['skill_name' => 'Unrelated', 'category' => 'Demo'], 'skill_id');
    $confirm = fn ($id) => DB::table('student_skills')->insert([
        'user_id' => $this->student->getKey(), 'skill_id' => $id, 'confirmed_at' => now(),
    ]);
    $confirm($unrelated);
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', 'skill_match')
        ->assertJsonPath('careers.0.path_id', $this->web)
        ->assertJsonPath('careers.0.skill_match', 0)
        ->assertJsonPath('careers.1.path_id', $this->data)
        ->assertJsonPath('careers.1.skill_match', 0);

    DB::table('career_path_skills')->where('path_id', $this->web)->pluck('skill_id')->each($confirm);
    $this->getJson("/api/career-paths/{$this->web}")->assertJsonPath('career.skill_match', 100)
        ->assertJsonPath('career.gap.state', 'complete')
        ->assertJsonPath('career.gap.missing', []);
});
