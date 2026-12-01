<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files kept in the database (Vercel has no disk): institution logos,
 * people's photos, notice attachments. The bytes live in their own table,
 * so listing files never loads them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('token', 40)->unique();      // in public links: unguessable, new for every upload
            $table->string('kind', 20);                 // logo, avatar, notice
            $table->string('file_name', 200);
            $table->string('mime', 80);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('media_contents', function (Blueprint $table) {
            $table->foreignId('media_id')->primary()->constrained('media')->cascadeOnDelete();
            $table->binary('content');
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->foreignId('logo_media_id')->nullable()->constrained('media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropConstrainedForeignId('logo_media_id'));
        Schema::dropIfExists('media_contents');
        Schema::dropIfExists('media');
    }
};
