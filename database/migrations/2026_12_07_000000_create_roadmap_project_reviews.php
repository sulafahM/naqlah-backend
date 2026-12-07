<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roadmaps', function (Blueprint $table) {
            $table->json('carried_items')->nullable();
        });
        Schema::create('roadmap_project_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('roadmap_items', 'item_id')->cascadeOnDelete();
            $table->foreignId('work_id')->nullable()->constrained('practical_works', 'work_id')->nullOnDelete();
            $table->json('demonstrated_concepts');
            $table->boolean('completed');
            $table->timestamp('reviewed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roadmap_project_reviews');
        Schema::table('roadmaps', function (Blueprint $table) {
            $table->dropColumn('carried_items');
        });
    }
};
