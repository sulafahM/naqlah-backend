<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class RoadmapProgress
{
    /** @return Collection<int,stdClass> */
    public function completed(int $user): Collection
    {
        return DB::table('roadmap_items as i')->join('roadmaps as r', 'i.roadmap_id', '=', 'r.roadmap_id')
            ->where('r.user_id', $user)->where('i.status', 'completed')->orderBy('i.item_id')
            ->get(['i.*', 'r.path_id']);
    }

    /** @return Collection<int, non-empty-array<array-key, mixed>> */
    public function completedActivities(int $user): Collection
    {
        return $this->completed($user)->map(fn ($item) => [
            'item_id' => $item->item_id, 'skill_id' => $item->skill_id, 'path_id' => $item->path_id,
            'roadmap_id' => $item->roadmap_id, 'title' => $item->title, 'status' => $item->status,
            ...json_decode($item->learning_content ?? '{}', true, flags: JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @param  Collection<int, stdClass>  $items  Items ordered by order_index.
     * @return array{total_activities: int, completed_activities: int, progress_percent: int, next_item: ?stdClass}
     */
    public function snapshot(Collection $items, int $carriedCount): array
    {
        $pending = $items->where('status', '!=', 'completed');
        $total = $items->count() + $carriedCount;
        $completed = $total - $pending->count();

        return [
            'total_activities' => $total,
            'completed_activities' => $completed,
            'progress_percent' => $total > 0 ? (int) round(100 * $completed / $total) : 100,
            'next_item' => $pending->first(),
        ];
    }

    /** Called by the backend after project analysis. Concepts must come from that analysis.
     * @param  list<string>  $demonstratedConcepts
     */
    public function recordAnalysis(int $userId, int $itemId, array $demonstratedConcepts): bool
    {
        return DB::transaction(function () use ($userId, $itemId, $demonstratedConcepts) {
            DB::table('users')->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            $item = DB::table('roadmap_items as i')->join('roadmaps as r', 'r.roadmap_id', '=', 'i.roadmap_id')
                ->where('r.user_id', $userId)->where('i.item_id', $itemId)
                ->firstOrFail(['i.*', 'r.status as roadmap_status']);
            if ($item->status === 'completed') {
                return true;
            }
            abort_unless($item->roadmap_status === 'active', 409, 'Roadmap changed. Reload the active plan.');
            $earlier = DB::table('roadmap_items')->where('roadmap_id', $item->roadmap_id)
                ->where('order_index', '<', $item->order_index)->where('status', '!=', 'completed')->exists();
            abort_if($earlier, 409, 'Complete the earlier activity first.');
            $required = json_decode($item->learning_content ?? '{}', true)['suggestedProject']['requiredConcepts'] ?? [];
            if (! $required || array_diff($required, $demonstratedConcepts)) {
                return false;
            }
            DB::table('roadmap_items')->where('item_id', $itemId)->update(['status' => 'completed']);

            return true;
        });
    }
}
