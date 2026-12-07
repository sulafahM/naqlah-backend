<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RoadmapProgress
{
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
