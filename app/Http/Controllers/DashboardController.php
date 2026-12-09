<?php

namespace App\Http\Controllers;

use App\Services\CareerMatching;
use App\Services\RoadmapProgress;
use App\Services\StudentSkills;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        private CareerMatching $matching,
        private StudentSkills $skills,
        private RoadmapProgress $roadmapProgress,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $userId = $user->getKey();
        $pathId = $this->matching->selectedPath($userId);
        $path = $pathId === null ? null : DB::table('career_paths')->where('path_id', $pathId)->first(['path_id', 'name']);
        $progress = $this->progressFor($userId, $pathId);
        $skills = $this->skills->confirmed($userId)->whereNotNull('confirmed_at')->values();

        $state = match (true) {
            $progress !== null => 'active',
            $path !== null => 'chosen',
            filled($user->academic_major), $skills->isNotEmpty() => 'incomplete',
            default => 'new',
        };

        return response()->json([
            'state' => $state,
            'profile' => $user->only(['user_id', 'full_name', 'email', 'academic_major']),
            'confirmed_skills' => $skills,
            'selected_pathway' => $path,
            'progress' => $progress,
            'completedActivities' => $this->roadmapProgress->completedActivities($userId),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function progress(Request $request): JsonResponse
    {
        $userId = $request->user()->getKey();

        return response()->json([
            'progress' => $this->progressFor($userId, $this->matching->selectedPath($userId)),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed>|null */
    private function progressFor(int $userId, ?int $pathId): ?array
    {
        if ($pathId === null) {
            return null;
        }

        $roadmap = DB::table('roadmaps')->where('user_id', $userId)->where('path_id', $pathId)
            ->where('status', 'active')->orderByDesc('roadmap_id')->first();
        if ($roadmap === null) {
            return null;
        }

        $items = DB::table('roadmap_items')->where('roadmap_id', $roadmap->roadmap_id)
            ->orderBy('order_index')->get();
        $carriedItems = json_decode($roadmap->carried_items ?? '[]', true);
        $progress = $this->roadmapProgress->snapshot($items, count($carriedItems));
        $next = $progress['next_item'];
        $project = json_decode($next->learning_content ?? '{}', true)['suggestedProject'] ?? null;

        return [
            'roadmap_id' => $roadmap->roadmap_id,
            'path_id' => $roadmap->path_id,
            'total_activities' => $progress['total_activities'],
            'completed_activities' => $progress['completed_activities'],
            'progress_percent' => $progress['progress_percent'],
            'next_activity' => $next === null ? null : [
                'item_id' => $next->item_id,
                'skill_id' => $next->skill_id,
                'title' => $next->title,
                'order' => $next->order_index,
                'status' => $next->status,
            ],
            'suggested_project' => is_array($project) && filled($project['title'] ?? null)
                && filled($project['description'] ?? null) && ! empty($project['requiredConcepts'])
                ? $project : null,
        ];
    }
}
