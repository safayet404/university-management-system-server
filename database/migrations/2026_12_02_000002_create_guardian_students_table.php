<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guardians have their own accounts (role "guardian", signing in with their
 * phone number). One guardian may look after several students.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained()->cascadeOnDelete();
            $table->string('relation')->nullable();          // Father, Mother, ...
            $table->timestamps();
            $table->unique(['guardian_user_id', 'student_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_students');
    }
};
