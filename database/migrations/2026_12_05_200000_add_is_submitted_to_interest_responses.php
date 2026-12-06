<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interest_responses', function (Blueprint $table) {
            $table->boolean('is_submitted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('interest_responses', function (Blueprint $table) {
            $table->dropColumn('is_submitted');
        });
    }
};
