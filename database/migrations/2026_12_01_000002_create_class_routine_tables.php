<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * School class routine: the bell schedule (periods, per shift) and, for each
 * section, which subject and teacher fill each period on each day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name');                         // 1st period, Tiffin
            $table->string('shift')->nullable();            // morning, day, evening; null = every shift
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_break')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('routine_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_period_id')->constrained()->cascadeOnDelete();
            $table->string('day', 10);                      // saturday … friday
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('faculty_profile_id')->nullable()->constrained('faculty_profiles')->nullOnDelete();
            $table->string('room', 30)->nullable();
            $table->timestamps();

            $table->unique(['student_group_id', 'class_period_id', 'day']);
            $table->index(['faculty_profile_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_slots');
        Schema::dropIfExists('class_periods');
    }
};
