<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interest_questions', function (Blueprint $table) {
            $table->text('example_text')->nullable();
            $table->unsignedSmallInteger('display_order')->nullable();
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('interest_questions', function (Blueprint $table) {
            $table->dropColumn(['example_text', 'display_order', 'is_active']);
        });
    }
};
