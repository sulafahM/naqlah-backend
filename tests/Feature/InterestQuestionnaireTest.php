<?php

use App\Models\User;
use Database\Seeders\InterestQuestionnaireSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('restores drafts and scores only current questionnaire ratings after complete submission', function () {
    foreach (['Web Development', 'Mobile Application Development', 'Cybersecurity', 'AI & Machine Learning', 'Network Engineering', 'Data Analytics'] as $name) {
        DB::table('career_paths')->insert(['name' => $name]);
    }
    $web = DB::table('career_paths')->where('name', 'Web Development')->value('path_id');
    $old = DB::table('interest_questions')->insertGetId(['path_id' => $web, 'question_text' => 'Previous question'], 'question_id');
    Sanctum::actingAs(User::create(['email' => 'survey@example.test', 'full_name' => 'Tester', 'password_hash' => 'test-password']));
    $save = '/api/interest-answers';
    $this->putJson($save, ['answers' => [['question_id' => $old, 'type' => 'rating', 'rating' => 1]]])->assertOk();
    $this->seed(InterestQuestionnaireSeeder::class);
    $questions = $this->getJson('/api/interest-questions')->assertJsonCount(12, 'questions')->json('questions');
    $this->seed(InterestQuestionnaireSeeder::class);
    $this->getJson('/api/interest-questions')->assertJsonPath('questions', $questions);
    $this->getJson($save)->assertJsonCount(0, 'answers');
    $answers = array_map(fn ($q) => ['question_id' => $q['question_id'], 'type' => 'do_not_understand'], $questions);
    $answers[0] = ['question_id' => $questions[0]['question_id'], 'type' => 'rating', 'rating' => 5];
    $this->putJson($save, ['final' => true, 'answers' => [$answers[0]]])->assertUnprocessable();
    $this->putJson($save, ['answers' => [$answers[0]]])->assertJsonCount(1, 'answers');
    $this->putJson($save, ['answers' => array_slice($answers, 0, 2)])->assertOk();
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', null)->assertJsonPath('careers.0.interest_match', null);
    $this->putJson($save, ['answers' => $answers])->assertOk();
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', null);
    $this->putJson($save, ['final' => true, 'answers' => $answers])->assertJsonCount(12, 'answers');
    $this->getJson('/api/career-matches')->assertJsonPath('ranking_basis', 'interest_match')
        ->assertJsonPath('careers.0.interest_match', 100)->assertJsonPath('careers.1.interest_match', null);
});
