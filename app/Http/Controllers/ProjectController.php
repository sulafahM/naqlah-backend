<?php

namespace App\Http\Controllers;

use App\Enums\SkillSource;
use App\Models\PracticalWork;
use App\Services\PythonSkillExtractor;
use App\Services\StudentSkills;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    public function __construct(private readonly StudentSkills $skills, private readonly PythonSkillExtractor $extractor) {}

    // Create a new project
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => 'nullable|integer|exists:university_courses,course_id',
            'work_type' => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'concepts' => 'sometimes|array|list|max:100',
            'concepts.*' => ['required', 'string', 'max:255', 'distinct:ignore_case', 'regex:/^[\\x20-\\x7E]+$/'],
            'github_url' => 'nullable|url|max:255',
        ]);

        $project = PracticalWork::create([
            ...$validated,
            'user_id' => $request->user()->user_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Project created successfully.',
            'project' => $project,
        ], 201);
    }

    // Get all projects belonging to the logged-in student
    public function index(Request $request): JsonResponse
    {
        $projects = PracticalWork::where(
            'user_id',
            $request->user()->user_id
        )->get();

        return response()->json([
            'success' => true,
            'message' => 'Projects retrieved successfully.',
            'projects' => $projects,
        ], 200);
    }

    // Get one project
    public function show(Request $request, int $id): JsonResponse
    {
        $project = PracticalWork::where(
            'user_id',
            $request->user()->user_id
        )->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Project retrieved successfully.',
            'project' => $project,
        ], 200);
    }

    // Update a project
    public function update(Request $request, int $id): JsonResponse
    {
        $project = PracticalWork::where(
            'user_id',
            $request->user()->user_id
        )->findOrFail($id);

        $validated = $request->validate([
            'course_id' => 'sometimes|nullable|integer|exists:university_courses,course_id',
            'work_type' => 'sometimes|required|string|max:255',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'concepts' => 'sometimes|array|list|max:100',
            'concepts.*' => ['required', 'string', 'max:255', 'distinct:ignore_case', 'regex:/^[\\x20-\\x7E]+$/'],
            'github_url' => 'sometimes|nullable|url|max:255',
        ]);

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide at least one field to update.',
            ], 422);
        }

        DB::transaction(function () use ($project, $validated) {
            $this->skills->lockStudent($project->user_id);
            $project->refresh();
            $project->fill($validated);
            $refresh = $project->isDirty(['description', 'concepts']) && DB::table('candidate_skills')
                ->where('user_id', $project->user_id)->where('source_type', 'practical_work')
                ->where('source_id', $project->getKey())->exists();
            $project->save();
            if ($refresh) {
                $text = trim($project->description."\n".implode("\n", $project->concepts ?? []));
                abort_if(mb_strlen($text) > 100000, 422, 'The stored activity must contain up to 100,000 characters of text.');
                $matches = $text === '' ? [] : $this->extractor->extract(SkillSource::PracticalWork, $text)['skills'];
                $this->skills->store($project->user_id, SkillSource::PracticalWork, [], $matches, sourceId: $project->getKey());
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Project updated successfully.',
            'project' => $project->fresh(),
        ], 200);
    }

    // Delete a project
    public function destroy(Request $request, int $id): JsonResponse
    {
        $project = PracticalWork::where(
            'user_id',
            $request->user()->user_id
        )->findOrFail($id);

        DB::transaction(function () use ($project) {
            $this->skills->lockStudent($project->user_id);
            $this->skills->removeWorkEvidence($project->user_id, $project->getKey());
            $project->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Project deleted successfully.',
        ], 200);
    }
}
