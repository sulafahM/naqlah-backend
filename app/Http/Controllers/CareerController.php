<?php

namespace App\Http\Controllers;

use App\Services\CareerMatching;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CareerController extends Controller
{
    public function __construct(private CareerMatching $matching) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'careers' => DB::table('career_paths')->orderBy('path_id')->get(),
        ]);
    }

    public function recommendations(Request $request): JsonResponse
    {
        $userId = $request->user()->getKey();

        return response()->json([
            ...$this->matching->evaluate($userId, DB::table('career_paths')->get()),
            'selected_path_id' => $this->matching->selectedPath($userId),
        ]);
    }

    public function show(Request $request, string $pathId): JsonResponse
    {
        $userId = $request->user()->getKey();
        $path = $this->path($pathId);

        return response()->json([
            'career' => $this->matching->evaluate($userId, collect([$path]))['careers']->first(),
            'selected_path_id' => $this->matching->selectedPath($userId),
        ]);
    }

    public function selection(Request $request): JsonResponse
    {
        return response()->json([
            'selected_path_id' => $this->matching->selectedPath($request->user()->getKey()),
        ]);
    }

    public function select(Request $request): JsonResponse
    {
        $data = $request->validate(['path_id' => 'required|integer:strict|min:1']);
        $path = $this->path((string) $data['path_id']);
        $userId = $request->user()->getKey();

        DB::transaction(function () use ($userId, $path) {
            DB::table('users')->where('user_id', $userId)->lockForUpdate()->first();
            if ($this->matching->selectedPath($userId) === $path->path_id) {
                return;
            }
            DB::table('career_selections')->where('user_id', $userId)
                ->where('is_current', true)->update(['is_current' => false]);
            DB::table('career_selections')->insert([
                'user_id' => $userId,
                'path_id' => $path->path_id,
                'is_current' => true,
            ]);
        });

        return response()->json(['selected_path_id' => $path->path_id]);
    }

    private function path(string $pathId): \stdClass
    {
        abort_unless(filter_var($pathId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);

        return DB::table('career_paths')->where('path_id', $pathId)->first() ?? abort(404, 'Career pathway not found.');
    }
}
