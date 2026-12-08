<?php

namespace App\Http\Controllers;

use App\Services\StudentSkills;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentSkillController extends Controller
{
    public function __construct(
        private readonly StudentSkills $skills
    ) {}

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->user_id;
        $candidates = $this->skills->candidates($userId);

        return response()->json([
            'data' => [
                'extracted' => $candidates
                    ->where('state', 'extracted')
                    ->values(),

                'confirmed' => $this->skills
                    ->confirmed($userId),

                'course_covered' => $candidates
                    ->where('state', 'course_covered')
                    ->values(),
            ],
        ]);
    }

    public function candidates(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->skills->candidates(
                $request->user()->user_id
            ),
        ]);
    }

    public function confirmed(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->skills->confirmed(
                $request->user()->user_id
            ),
        ]);
    }

    public function addManual(Request $request): JsonResponse
    {
        $data = $request->validate(['skill_name' => ['required', 'string', 'max:255']]);

        return response()->json(['data' => $this->skills->addManual($request->user()->user_id, $data['skill_name'])]);
    }

    public function removeConfirmed(Request $request, string $skillId): JsonResponse
    {
        $this->skills->removeConfirmed($request->user()->user_id, $this->numericRouteId($skillId));

        return response()->json(['success' => true]);
    }

    public function confirm(
        Request $request,
        string $candidateId
    ): JsonResponse {
        return response()->json([
            'data' => $this->skills->decide(
                $request->user()->user_id,
                $this->numericRouteId($candidateId),
                'confirmed'
            ),
        ]);
    }

    public function reject(
        Request $request,
        string $candidateId
    ): JsonResponse {
        return response()->json([
            'data' => $this->skills->decide(
                $request->user()->user_id,
                $this->numericRouteId($candidateId),
                'rejected'
            ),
        ]);
    }
}
