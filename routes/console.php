<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A platform admin: signs in without an institution code and manages every
// institution at /platform. Run once against the live database:
//   php artisan platform:admin you@example.com --name="Your Name"
Artisan::command('platform:admin {email} {--name=Platform Admin}', function (string $email) {
    $user = \App\Models\User::whereNull('institution_id')->where('email', $email)->first();
    $password = $this->secret('Password (at least 8 characters, letters and numbers)');

    if (strlen((string) $password) < 8 || ! preg_match('/[a-z]/i', $password) || ! preg_match('/\d/', $password)) {
        $this->error('The password needs at least 8 characters with letters and numbers.');
        return 1;
    }

    $user ??= new \App\Models\User(['email' => $email]);
    $user->forceFill([
        'name'              => $user->name ?: $this->option('name'),
        'password'          => $password,
        'status'            => 'active',
        'is_platform_admin' => true,
    ])->save();

    $this->info("Platform admin ready: {$email}. Sign in without an institution code.");
})->purpose('Create or update a platform admin account');

// Re-runs only the school/coaching part of the demo seed (sections or batches,
// attendance, monthly fees, term exams, routine) for one demo institution,
// after first removing whatever a stopped run left behind. The base demo data
// (users, students, teachers...) is kept.
//   php artisan demo:reseed-groups demo-school
Artisan::command('demo:reseed-groups {institution}', function (string $institution) {
    $model = \App\Models\Institution::where('slug', $institution)->first();
    if (! $model) {
        $this->error("No institution with the code \"{$institution}\".");
        return 1;
    }
    if (! $model->is_demo || $model->type === 'university') {
        $this->error("{$model->name} is not a school or coaching demo institution. Nothing was changed.");
        return 1;
    }

    $id = $model->id;
    $counts = [
        'sections/batches' => DB::table('student_groups')->where('institution_id', $id)->count(),
        'term exams'       => DB::table('term_exams')->where('institution_id', $id)->count(),
        'monthly invoices' => DB::table('fee_invoices')->where('institution_id', $id)->whereNotNull('student_group_id')->count(),
    ];
    $this->line("{$model->name} ({$model->slug}, {$model->type}) has: " . collect($counts)->map(fn ($n, $k) => "{$n} {$k}")->implode(', '));
    if (! $this->confirm('Remove these (with their attendance, marks and routine) and seed them again?', true)) {
        return 1;
    }

    DB::transaction(function () use ($id) {
        // fee_payments, exam marks/remarks/schedules, group members/subjects,
        // daily attendance and routine slots go with their parent rows (cascade)
        DB::table('fee_invoices')->where('institution_id', $id)->whereNotNull('student_group_id')->delete();
        DB::table('term_exams')->where('institution_id', $id)->delete();
        DB::table('routine_slots')->where('institution_id', $id)->delete();
        DB::table('class_periods')->where('institution_id', $id)->delete();
        DB::table('student_groups')->where('institution_id', $id)->delete();
    });
    $this->info('Old section/batch data removed. Seeding again (this takes a while on Neon)...');

    \App\Support\Institution::run($model, fn () => app(\Database\Seeders\SchoolDemoSeeder::class)
        ->setContainer(app())->setCommand($this)->__invoke());
})->purpose('Re-seed the sections/batches part of a school or coaching demo');

// Clears the university-only student fields (department, program, semester,
// CGPA, graduated/on-leave) that the base demo seed gave a school or coaching
// demo. Newer seeds do this by themselves.
//   php artisan demo:tidy-students demo-school
Artisan::command('demo:tidy-students {institution}', function (string $institution) {
    $model = \App\Models\Institution::where('slug', $institution)->first();
    if (! $model || ! $model->is_demo || $model->type === 'university') {
        $this->error("\"{$institution}\" is not a school or coaching demo institution. Nothing was changed.");
        return 1;
    }

    $count = \App\Support\Institution::run($model, fn () => \Database\Seeders\SchoolDemoSeeder::tidyStudents());
    $this->info("{$model->name}: {$count} students tidied.");
})->purpose('Clear university-only fields from a school or coaching demo\'s students');

// Wipes a demo institution's data and seeds it again with the current demo
// seeders. Keeps the institution itself, its settings and logo, its roles and
// its platform subscription payments. Only for demo institutions.
//   php artisan demo:reset demo-coaching
Artisan::command('demo:reset {institution} {--force : Do not ask for confirmation}', function (string $institution) {
    $model = \App\Models\Institution::where('slug', $institution)->first();
    if (! $model || ! $model->is_demo) {
        $this->error("\"{$institution}\" is not a demo institution. Nothing was changed.");
        return 1;
    }

    $id = $model->id;
    $keep = ['institutions', 'settings', 'media', 'institution_payments'];
    $tables = collect(\Illuminate\Support\Facades\Schema::getTableListing(schema: null, schemaQualified: false))
        ->reject(fn ($t) => in_array($t, $keep, true))
        ->filter(fn ($t) => \Illuminate\Support\Facades\Schema::hasColumn($t, 'institution_id'))
        ->values();
    $users = DB::table('users')->where('institution_id', $id)->pluck('id');

    $this->line("{$model->name} ({$model->slug}, {$model->type}): {$users->count()} users and everything they made will be deleted, then seeded again.");
    if (! $this->option('force') && ! $this->confirm('Go ahead?', false)) {
        return 1;
    }

    DB::transaction(function () use ($id, $tables, $users) {
        DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)->whereIn('tokenable_id', $users)->delete();
        DB::table('model_has_roles')->where('model_type', \App\Models\User::class)->whereIn('model_id', $users)->delete();
        DB::table('model_has_permissions')->where('model_type', \App\Models\User::class)->whereIn('model_id', $users)->delete();
        DB::table('activity_log')->where('causer_type', \App\Models\User::class)->whereIn('causer_id', $users)->delete();

        // Parents before children would break foreign keys: keep deleting
        // whatever no longer has rows pointing at it until all are empty
        $left = $tables->all();
        for ($pass = 0; $left && $pass < 20; $pass++) {
            foreach ($left as $i => $table) {
                try {
                    DB::transaction(fn () => DB::table($table)->where('institution_id', $id)->delete());
                    unset($left[$i]);
                } catch (\Illuminate\Database\QueryException) {
                    // Still referenced; try again on the next pass
                }
            }
        }
        if ($left) {
            throw new \RuntimeException('Could not empty: ' . implode(', ', $left));
        }
    });
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->info('Old demo data removed. Seeding again (this takes a while on Neon)...');

    \App\Support\InstitutionSetup::provision($model);
    \App\Support\Institution::run($model, fn () => app(\Database\Seeders\DatabaseSeeder::class)
        ->setContainer(app())->setCommand($this)->seedInstitution());
    $this->info("{$model->name} is ready.");
})->purpose('Delete and re-seed a demo institution');
