<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CareerMatching
{
    public function selectedPath(int $userId): ?int
    {
        return DB::table('career_selections')
            ->where('user_id', $userId)->where('is_current', true)
            ->orderByDesc('selection_id')->value('path_id');
    }

    /**
     * @param  Collection<int, \stdClass>  $paths
     * @return array{ranking_basis: ?string, confirmed_skill_count: int, careers: Collection<int, covariant array<string, mixed>>}
     */
    public function evaluate(int $userId, Collection $paths): array
    {
        $confirmed = DB::table('student_skills')->where('user_id', $userId)
            ->whereNotNull('confirmed_at')->pluck('skill_id');

        $requirements = DB::table('career_path_skills as requirements')
            ->join('skills', 'skills.skill_id', '=', 'requirements.skill_id')
            ->whereIn('requirements.path_id', $paths->pluck('path_id'))
            ->orderBy('skills.skill_id')
            ->get(['requirements.path_id', 'skills.skill_id', 'skills.skill_name', 'requirements.is_foundational'])
            ->groupBy('path_id');

        $ratings = DB::table('interest_responses as answers')
            ->join('interest_questions as questions', 'questions.question_id', '=', 'answers.question_id')
            ->where('questions.is_active', true)
            ->where('answers.user_id', $userId)
            ->whereIn('questions.path_id', $paths->pluck('path_id'))
            ->whereNotExists(function ($incomplete) use ($userId) {
                $incomplete->selectRaw('1')->from('interest_questions as active')
                    ->where('active.is_active', true)
                    ->whereNotIn('active.question_id', DB::table('interest_responses')
                        ->select('question_id')->where('user_id', $userId)->where('is_submitted', true));
            })
            ->whereBetween('answers.rating', [1, 5])
            ->get(['questions.path_id', 'answers.rating'])->groupBy('path_id');

        $careers = $paths->map(function ($path) use ($confirmed, $requirements, $ratings) {
            $required = $requirements->get($path->path_id, collect())->unique('skill_id')
                ->map(fn ($skill) => [
                    'skill_id' => $skill->skill_id,
                    'skill_name' => $skill->skill_name,
                    'is_foundational' => (bool) $skill->is_foundational,
                ])->values();
            $matched = $required->whereIn('skill_id', $confirmed)->values();
            $missing = $required->whereNotIn('skill_id', $confirmed)->values();
            $valid = $ratings->get($path->path_id, collect());
            $hasSkillScore = $confirmed->isNotEmpty() && $required->isNotEmpty();

            $gap = match (true) {
                $confirmed->isEmpty() => [
                    'state' => 'foundational',
                    'foundational_skills' => $required->where('is_foundational', true)->values(),
                ],
                $required->isEmpty() => ['state' => 'requirements_unavailable'],
                default => [
                    'state' => $missing->isEmpty() ? 'complete' : 'conventional',
                    'required' => $required,
                    'matched' => $matched,
                    'missing' => $missing,
                ],
            };

            return [
                'path_id' => $path->path_id,
                'name' => $path->name,
                'profile_version' => $path->profile_version,
                'skill_match' => $hasSkillScore ? 100 * $matched->count() / $required->count() : null,
                'interest_match' => $valid->isEmpty() ? null : 25 * ($valid->avg('rating') - 1),
                'valid_interest_answers' => $valid->count(),
                'gap' => $gap,
            ];
        });

        $score = $confirmed->isNotEmpty() ? 'skill_match' : 'interest_match';
        $hasScore = $careers->contains(fn ($career) => $career[$score] !== null);
        $ordered = $careers->sort(fn ($a, $b) => (($b[$score] ?? -1) <=> ($a[$score] ?? -1)) ?: ($a['path_id'] <=> $b['path_id'])
        )->values()->map(function ($career) {
            foreach (['skill_match', 'interest_match'] as $key) {
                if ($career[$key] !== null) {
                    $career[$key] = round($career[$key], 2);
                }
            }

            return $career;
        });

        return [
            'ranking_basis' => $hasScore ? $score : null,
            'confirmed_skill_count' => $confirmed->count(),
            'careers' => $ordered,
        ];
    }
}
