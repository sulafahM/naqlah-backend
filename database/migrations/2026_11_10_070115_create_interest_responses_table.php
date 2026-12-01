<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interest_responses', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->constrained('users', 'user_id')
                ->cascadeOnDelete();

            $table->foreignId('question_id')
                ->constrained('interest_questions', 'question_id')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('rating')->nullable();

            $table->primary(['user_id', 'question_id']);
        });

        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement("
                    CREATE TRIGGER interest_responses_rating_$event
                    BEFORE $event ON interest_responses
                    WHEN NEW.rating IS NOT NULL AND (typeof(NEW.rating) != 'integer' OR NEW.rating NOT BETWEEN 1 AND 5)
                    BEGIN
                        SELECT RAISE(ABORT, 'Interest rating must be an integer from 1 to 5');
                    END
                ");
            }

            return;
        }

        DB::statement('
            ALTER TABLE interest_responses
            ADD CONSTRAINT interest_responses_rating_check
            CHECK (rating IS NULL OR rating BETWEEN 1 AND 5)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('interest_responses');
    }
};
