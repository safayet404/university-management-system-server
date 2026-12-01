<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Notice board: an institution tells everyone, or some roles (teachers,
 * guardians…) or sections/batches (their students and guardians).
 * Shown at the top of the app while valid; kept on the Notices page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->string('audience', 8)->default('all');   // all | some (see notice_targets)
            $table->boolean('is_active')->default(true);     // off: only the people who post notices see it
            $table->boolean('popup')->default(false);        // opens by itself until read
            $table->timestamp('valid_from');
            $table->timestamp('valid_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'valid_from']);
        });

        Schema::create('notice_targets', function (Blueprint $table) {
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 8);                       // role | group
            $table->unsignedBigInteger('target_id');
            $table->primary(['notice_id', 'type', 'target_id']);
        });

        Schema::create('notice_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('notice_reads', function (Blueprint $table) {
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();   // hidden from the bar at the top
            $table->primary(['notice_id', 'user_id']);
            $table->index('user_id');
        });

        // Existing institutions: their admins may post notices
        $permission = Permission::findOrCreate('notices.manage', 'web');
        Role::whereIn('name', ['super-admin', 'admin'])->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_reads');
        Schema::dropIfExists('notice_files');
        Schema::dropIfExists('notice_targets');
        Schema::dropIfExists('notices');
    }
};
