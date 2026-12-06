<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterestAnswerController extends Controller
{
    public function questions(): JsonResponse
    {
        return response()->json([
            'questions' => DB::table('interest_questions')->where('is_active', true)->orderBy('display_order')->orderBy('question_id')->get(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $answers = DB::table('interest_responses as answers')
            ->join('interest_questions as questions', 'questions.question_id', '=', 'answers.question_id')
            ->where('questions.is_active', true)
            ->where('answers.user_id', $request->user()->getKey())
            ->orderBy('answers.question_id')
            ->get(['answers.question_id', 'questions.path_id', 'answers.rating'])
            ->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'path_id' => $answer->path_id,
                'type' => $answer->rating === null ? 'do_not_understand' : 'rating',
                'rating' => $answer->rating,
            ]);

        return response()->json(['answers' => $answers]);
    }

    public function save(Request $request): JsonResponse
    {
        /** @var array{answers: list<array{question_id: int, type: string, rating?: int|null}>} $data */
        $data = $request->validate([
            'final' => 'sometimes|boolean:strict',
            'answers' => 'required|array|list|min:1|max:200',
            'answers.*' => 'required|array:question_id,type,rating',
            'answers.*.question_id' => ['bail', 'required', 'integer:strict', 'min:1', 'distinct', Rule::exists('interest_questions', 'question_id')->where('is_active', true)],
            'answers.*.type' => 'required|in:rating,do_not_understand',
            'answers.*.rating' => 'required_if:answers.*.type,rating|prohibited_if:answers.*.type,do_not_understand|nullable|integer:strict|between:1,5',
        ]);

        if ($request->boolean('final') && count($data['answers']) !== DB::table('interest_questions')->where('is_active', true)->count()) {
            throw ValidationException::withMessages(['answers' => 'Please answer every survey question before submitting.']);
        }

        $rows = collect($data['answers'])->sortBy('question_id')->map(fn ($answer) => [
            'user_id' => $request->user()->getKey(),
            'question_id' => $answer['question_id'],
            'rating' => $answer['rating'] ?? null,
            'is_submitted' => $request->boolean('final'),
        ])->values()->all();

        // A saved null is an explicit response. An unanswered question has no row.
        DB::table('interest_responses')->upsert($rows, ['user_id', 'question_id'], ['rating', 'is_submitted']);

        return $this->index($request);
    }
}
