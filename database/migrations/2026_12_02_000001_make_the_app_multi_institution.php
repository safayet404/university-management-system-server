<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One deployment now serves many institutions (universities, schools and
 * coaching centres). Every row of institution data gets an institution_id,
 * codes and IDs become unique per institution, and roles belong to an
 * institution (Spatie permission "teams", team_id = institution id).
 *
 * An existing database is moved, untouched, into one institution named
 * after APP_NAME (or INSTITUTION_NAME) with the INSTITUTION_TYPE it ran as.
 */
return new class extends Migration
{
    /** Tables holding one institution's data */
    private const TABLES = [
        'users', 'page_visits', 'departments', 'programs', 'student_profiles', 'faculty_profiles',
        'courses', 'enrollments', 'attendance_sessions', 'attendance_records', 'exams', 'exam_results',
        'course_grades', 'fee_structures', 'fee_invoices', 'fee_payments', 'admissions', 'library_books',
        'library_members', 'book_issues', 'timetable_slots', 'notifications', 'settings', 'sent_emails',
        'class_levels', 'subjects', 'student_groups', 'group_members', 'group_subjects', 'daily_attendances',
        'daily_attendance_records', 'term_exams', 'exam_marks', 'exam_remarks', 'class_periods',
        'routine_slots', 'exam_schedules',
    ];

    /** Single-column unique indexes that become unique per institution */
    private const UNIQUES = [
        'users'            => ['email', 'employee_id', 'student_id'],
        'departments'      => ['code'],
        'programs'         => ['code'],
        'student_profiles' => ['student_id'],
        'faculty_profiles' => ['employee_id'],
        'courses'          => ['code'],
        'fee_invoices'     => ['invoice_number'],
        'fee_payments'     => ['transaction_id'],
        'admissions'       => ['application_number', 'email'],
        'library_books'    => ['isbn'],
        'library_members'  => ['member_id'],
        'settings'         => ['key'],
        'class_levels'     => ['code'],
        'subjects'         => ['code'],
    ];

    public function up(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();              // sign-in code, e.g. green-valley
            $table->string('type', 20);                    // university, school, coaching (never changes)
            $table->string('status', 20)->default('active'); // active, suspended
            $table->boolean('is_demo')->default(false);    // allows password-less read-only demo sign-in
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_admin')->default(false);
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($pgsql) {
                $column = $table->foreignId('institution_id')->nullable()->index();
                if ($pgsql) {
                    $column->constrained()->restrictOnDelete();
                }
            });
        }

        // ── Spatie teams: roles belong to an institution ──────────
        // (a fresh database already got these from the permission migration,
        // which reads config('permission.teams'))
        $addTeams = ! Schema::hasColumn('roles', 'team_id');
        if ($addTeams) {
            Schema::table('roles', function (Blueprint $table) {
                $table->unsignedBigInteger('team_id')->nullable()->index();
            });
            $this->rebuildPivot('model_has_roles', 'role_id', 'roles');
            $this->rebuildPivot('model_has_permissions', 'permission_id', 'permissions');
        }

        // ── Move an existing installation into its own institution ─
        if (DB::table('users')->exists() || DB::table('roles')->exists()) {
            $name = env('INSTITUTION_NAME') ?: config('app.name');
            $id   = DB::table('institutions')->insertGetId([
                'name'       => $name,
                'slug'       => env('INSTITUTION_SLUG') ?: (Str::slug($name) ?: 'main'),
                'type'       => in_array(config('app.institution_type'), ['university', 'school', 'coaching'], true) ? config('app.institution_type') : 'university',
                'status'     => 'active',
                'is_demo'    => ! empty(config('app.demo_roles')),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (self::TABLES as $name) {
                DB::table($name)->update(['institution_id' => $id]);
            }
            DB::table('roles')->update(['team_id' => $id]);
            DB::table('model_has_roles')->update(['team_id' => $id]);
            DB::table('model_has_permissions')->update(['team_id' => $id]);
        }

        // ── Codes and IDs are unique per institution ───────────────
        foreach (self::UNIQUES as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($name, $columns) {
                foreach ($columns as $column) {
                    $table->dropUnique("{$name}_{$column}_unique");
                    $table->unique(['institution_id', $column]);
                }
            });
        }
        Schema::table('timetable_slots', function (Blueprint $table) {
            $table->dropUnique('unique_room_slot');
            $table->unique(['institution_id', 'day_of_week', 'start_time', 'room', 'semester', 'academic_year'], 'unique_room_slot');
        });
        if ($addTeams) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropUnique('roles_name_guard_name_unique');
                $table->unique(['team_id', 'name', 'guard_name']);
            });
        }

        // Every row now names its institution (users may be platform admins without one)
        if ($pgsql) {
            foreach (array_diff(self::TABLES, ['users']) as $name) {
                DB::statement("ALTER TABLE {$name} ALTER COLUMN institution_id SET NOT NULL");
            }
        }
    }

    /**
     * Spatie's team-aware pivots have team_id in the primary key. Primary keys
     * cannot be changed in place on every database, so the table is copied.
     */
    private function rebuildPivot(string $name, string $key, string $parent): void
    {
        $temp = "{$name}_with_team";

        Schema::create($temp, function (Blueprint $table) use ($temp, $key, $parent) {
            $table->unsignedBigInteger($key);
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('team_id');
            // Index names are unique per database and the old table still exists, so these are new names
            $table->index(['model_id', 'model_type'], "{$temp}_model_index");
            $table->index('team_id', "{$temp}_team_index");
            $table->foreign($key)->references('id')->on($parent)->cascadeOnDelete();
            $table->primary(['team_id', $key, 'model_id', 'model_type'], "{$temp}_primary");
        });

        // team_id is filled in by the institution move above; 0 stands for "not yet known"
        DB::table($temp)->insertUsing([$key, 'model_type', 'model_id', 'team_id'],
            DB::table($name)->select($key, 'model_type', 'model_id', DB::raw('0')));

        Schema::drop($name);
        Schema::rename($temp, $name);
    }

    public function down(): void
    {
        throw new \RuntimeException('This migration cannot be undone: institutions would lose their data separation.');
    }
};
