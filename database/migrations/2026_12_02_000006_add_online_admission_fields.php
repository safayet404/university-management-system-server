<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online admission form: parents apply from the institution's public link.
 * Schools and coaching centres apply for a class (no email or semester
 * needed); where an application came from is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('semester')->nullable()->change();
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->default('office');   // office | online
        });
    }

    public function down(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_level_id');
            $table->dropColumn('source');
        });
    }
};
